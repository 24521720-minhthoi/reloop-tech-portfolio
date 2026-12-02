<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;

class SepayAdminController extends Controller
{
    public const STATUSES = ['APPLIED', 'REVIEW', 'AMOUNT_MISMATCH', 'ACCOUNT_MISMATCH', 'BANK_MISMATCH', 'UNMATCHED', 'AMBIGUOUS_REFERENCE', 'EXTRA_PAYMENT_REVIEW', 'DUPLICATE_REFERENCE_REVIEW', 'PENDING_CONFIGURATION', 'IGNORED_OUTGOING'];

    public function index(Request $request)
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['test', 'live'])], 'status' => ['nullable', Rule::in(self::STATUSES)],
            'q' => 'nullable|string|max:100', 'needs_review' => 'nullable|boolean',
            'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
        $mode = $data['mode'] ?? config('sepay.mode');
        $all = DB::table('sepay_webhook_events')->where('mode', $mode);
        $review = fn ($query) => $query->whereNotIn('status', ['APPLIED', 'IGNORED_OUTGOING'])->whereNull('reviewed_at');
        $events = DB::table('sepay_webhook_events as e')
            ->leftJoin('payment_transactions as t', 't.transaction_id', '=', 'e.transaction_id')
            ->leftJoin('payments as p', 'p.payment_id', '=', 't.payment_id')
            ->leftJoin('users as u', 'u.user_id', '=', 'e.reviewed_by')->where('e.mode', $mode)
            ->select('e.id', 'e.mode', 'e.sepay_id', 'e.status', 'e.transfer_type', 'e.amount', 'e.account_last_four', 'e.gateway', 'e.reference', 'e.transfer_reference', 'e.created_at', 'e.reviewed_at', 'e.review_note', 'u.full_name as reviewer_name', 'p.order_id', 't.amount as expected_amount');
        if (!empty($data['status'])) $events->where('e.status', $data['status']);
        if (!empty($data['needs_review'])) $events->whereNotIn('e.status', ['APPLIED', 'IGNORED_OUTGOING'])->whereNull('e.reviewed_at');
        if (!empty($data['q'])) {
            $search = '%'.$data['q'].'%';
            $events->where(fn ($query) => $query->where('e.sepay_id', 'like', $search)->orWhere('e.reference', 'like', $search)->orWhere('e.transfer_reference', 'like', $search)->orWhere('p.order_id', 'like', $search));
        }
        $iso = fn ($value) => $value ? Carbon::parse($value, config('app.timezone'))->toIso8601String() : null;
        $page = $events->orderByDesc('e.id')->paginate($data['per_page'] ?? 20);
        $page->getCollection()->transform(function ($event) use ($iso) {
            $event->created_at = $iso($event->created_at);
            $event->reviewed_at = $iso($event->reviewed_at);
            return $event;
        });
        return $this->successResponse([
            'configuration' => [
                'enabled' => (bool)config('sepay.enabled'), 'mode' => config('sepay.mode'),
                'ready' => config('sepay.mode') === 'live' ? CheckoutService::automaticBanking() : (config('sepay.enabled') && filled(config('sepay.api_key')) && filled(config('sepay.test_account'))),
                'key_configured' => filled(config('sepay.api_key')),
                'checkout_enabled' => CheckoutService::bankCheckoutReady(),
                'bank_name' => config('checkout.bank_name'), 'account_last_four' => substr((string)config('checkout.bank_account'), -4),
                'account_name' => config('checkout.bank_account_name'),
            ],
            'summary' => ['received' => (clone $all)->count(), 'applied' => (clone $all)->where('status', 'APPLIED')->count(), 'needs_review' => $review(clone $all)->count(), 'last_received_at' => $iso((clone $all)->max('created_at'))],
            'events' => $page,
        ]);
    }

    public function review(Request $request, int $id)
    {
        $data = $request->validate(['note' => 'required|string|min:10|max:1000']);
        DB::transaction(function () use ($id, $request, $data) {
            $event = DB::table('sepay_webhook_events')->where('id', $id)->lockForUpdate()->first();
            abort_unless($event, 404);
            abort_if(in_array($event->status, ['APPLIED', 'IGNORED_OUTGOING'], true) || $event->reviewed_at, 409, 'Giao dịch không còn chờ kiểm tra.');
            // A review note never executes a transfer, credits a wallet or marks an order paid.
            DB::table('sepay_webhook_events')->where('id', $id)->update(['reviewed_at' => now(), 'reviewed_by' => $request->user()->user_id, 'review_note' => $data['note'], 'updated_at' => now()]);
        });
        return $this->successResponse(['id' => $id], 'Đã lưu kết quả kiểm tra. Trạng thái thanh toán của đơn được giữ nguyên.');
    }
}
