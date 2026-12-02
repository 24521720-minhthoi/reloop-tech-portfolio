<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Order, PaymentTransaction};
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\{CheckoutService, OrderMailService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB};

class SepayWebhookController extends Controller
{
    public function health()
    {
        return response()->json(['service' => 'ReLoop SePay webhook', 'mode' => config('sepay.mode'), 'method' => 'POST', 'authentication' => 'API Key']);
    }

    public function receive(Request $request, OrderRepositoryInterface $orders)
    {
        $mode = config('sepay.mode');
        abort_unless(config('sepay.enabled') && in_array($mode, ['test', 'live'], true), 404);
        abort_if($mode === 'test' && !app()->environment(['local', 'testing']), 404);
        $key = config('sepay.api_key');
        abort_unless(filled($key) && preg_match('/^Apikey (.+)$/i', $request->header('Authorization', ''), $auth) && hash_equals($key, $auth[1]), 401);
        abort_unless($request->isJson() && strlen($request->getContent()) <= 65536, 415);
        $data = $request->validate([
            'id' => ['required', 'regex:/^[0-9]{1,30}$/'],
            'accountNumber' => 'required|string|max:40',
            'gateway' => ($mode === 'live' ? 'required' : 'nullable').'|string|max:50',
            'transferType' => 'required|in:in,out',
            'transferAmount' => 'required|integer|min:1|max:1000000000000',
            'code' => 'nullable|string|max:100', 'content' => 'nullable|string|max:1000',
            'referenceCode' => ($mode === 'live' ? 'required' : 'nullable').'|string|max:100',
        ]);
        $canonical = ['id' => (string)$data['id'], 'account' => $data['accountNumber'], 'type' => $data['transferType'], 'amount' => (int)$data['transferAmount'], 'code' => $data['code'] ?? '', 'content' => $data['content'] ?? '', 'reference' => $data['referenceCode'] ?? ''];
        // Preserve fingerprints of existing Test mode events.
        if ($mode === 'live') $canonical['gateway'] = strtolower($data['gateway']);
        $fingerprint = hash('sha256', json_encode($canonical));
        $eventLock = Cache::lock('sepay-'.$mode.'-event-'.$data['id'], 30);
        abort_unless($eventLock->get(), 409, 'Đang xử lý giao dịch, vui lòng gửi lại.');
        $referenceLock = null;
        $mailOrder = null;
        try {
            if ($mode === 'live') {
                $referenceLock = Cache::lock('sepay-bank-ref-'.hash('sha256', strtolower($data['gateway']).'|'.$data['accountNumber'].'|'.$data['referenceCode']), 30);
                abort_unless($referenceLock->get(), 409, 'Đang đối soát mã ngân hàng, vui lòng gửi lại.');
            }
            $result = DB::transaction(function () use ($data, $mode, $fingerprint, $orders, &$mailOrder) {
                $old = DB::table('sepay_webhook_events')->where('mode', $mode)->where('sepay_id', (string)$data['id'])->lockForUpdate()->first();
                $account = $mode === 'live' ? config('checkout.bank_account') : config('sepay.test_account');
                $configured = filled($account) && ($mode !== 'live' || CheckoutService::bankReady());
                if ($old) {
                    abort_unless(hash_equals($old->fingerprint, $fingerprint), 409, 'Mã giao dịch đã tồn tại với dữ liệu khác.');
                    if ($old->status !== 'PENDING_CONFIGURATION' || !$configured) return ['duplicate' => true, 'status' => $old->status];
                }
                preg_match_all('/\bRL([a-f0-9]{20})\b/i', ($data['code'] ?? '').' '.($data['content'] ?? ''), $matches);
                $codes = array_values(array_unique(array_map('strtolower', $matches[1])));
                $event = $old?->id ?? DB::table('sepay_webhook_events')->insertGetId([
                    'mode' => $mode, 'sepay_id' => (string)$data['id'], 'fingerprint' => $fingerprint, 'status' => 'RECEIVED',
                    'transfer_type' => $data['transferType'], 'amount' => (int)$data['transferAmount'],
                    'account_last_four' => substr($data['accountNumber'], -4), 'gateway' => $data['gateway'] ?? null,
                    'transfer_reference' => count($codes) === 1 ? 'RL'.$codes[0] : null,
                    'reference' => $data['referenceCode'] ?? null, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $status = 'UNMATCHED';
                $transaction = null;
                if ($data['transferType'] === 'out') $status = 'IGNORED_OUTGOING';
                elseif (!$configured) $status = 'PENDING_CONFIGURATION';
                elseif (!hash_equals((string)$account, $data['accountNumber'])) $status = 'ACCOUNT_MISMATCH';
                elseif ($mode === 'live' && strcasecmp($data['gateway'], (string)config('checkout.bank_name')) !== 0) $status = 'BANK_MISMATCH';
                elseif (count($codes) > 1) $status = 'AMBIGUOUS_REFERENCE';
                elseif (count($codes) === 1) {
                    $provider = $mode === 'live' ? 'BANKING' : 'SANDBOX';
                    $candidates = PaymentTransaction::with('payment.order')->where('provider', $provider)
                        ->whereRaw("LOWER(REPLACE(transaction_id,'-','')) LIKE ?", ['%'.$codes[0]])->limit(2)->get();
                    if ($candidates->count() === 1 && $candidates[0]->payment->order->payment_method === $provider) {
                        // Same lock order as cancellation and the existing payment callback.
                        Order::whereKey($candidates[0]->payment->order_id)->lockForUpdate()->firstOrFail();
                        $transaction = PaymentTransaction::whereKey($candidates[0]->transaction_id)->lockForUpdate()->firstOrFail();
                        $payment = $transaction->payment()->lockForUpdate()->firstOrFail();
                        if ((int)$transaction->amount !== (int)$data['transferAmount']) $status = 'AMOUNT_MISMATCH';
                        elseif ($mode === 'live' && DB::table('sepay_webhook_events')->where('mode', 'live')->where('reference', $data['referenceCode'])->where('id', '!=', $event)->whereIn('status', ['APPLIED', 'REVIEW'])->exists()) $status = 'DUPLICATE_REFERENCE_REVIEW';
                        elseif (in_array($transaction->status, ['SUCCESS', 'REFUND_PENDING', 'REFUNDED'], true) || $payment->status === 'PAID') $status = 'EXTRA_PAYMENT_REVIEW';
                        else {
                            $processed = $orders->processPaymentCallback([
                                'transaction_id' => $transaction->transaction_id, 'amount' => (int)$data['transferAmount'],
                                'status' => 'SUCCESS', 'idempotency_key' => 'sepay:'.$mode.':'.$data['id'],
                                'provider' => $mode === 'live' ? 'SEPAY_LIVE' : 'SEPAY_TEST',
                                'sepay_id' => (string)$data['id'], 'bank_reference' => $data['referenceCode'] ?? null,
                            ]);
                            $status = ($processed['payment_status'] ?? null) === 'PAID'
                                ? (($processed['is_duplicate'] ?? false) ? 'EXTRA_PAYMENT_REVIEW' : 'APPLIED') : 'REVIEW';
                            if ($status === 'APPLIED') $mailOrder = $processed['order_id'];
                        }
                    }
                }
                DB::table('sepay_webhook_events')->where('id', $event)->update(['status' => $status, 'transaction_id' => $transaction?->transaction_id, 'updated_at' => now()]);
                return ['duplicate' => false, 'status' => $status];
            }, 3);
        } finally {
            $referenceLock?->release();
            $eventLock->release();
        }
        if ($mailOrder) dispatch(fn () => app(OrderMailService::class)->send($mailOrder, true))->afterResponse();
        // Receipt acknowledgement is distinct from confirmation that an order was paid.
        return response()->json(['success' => true, 'mode' => $mode, 'status' => $result['status'], 'duplicate' => $result['duplicate']]);
    }
}
