<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Order, PaymentTransaction};
use App\Services\{CheckoutService, OrderMailService, PaymentService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function options(CheckoutService $checkout) { return $this->successResponse($checkout->options()); }
    public function benefits(Request $request, CheckoutService $checkout)
    {
        $data = $request->validate(['listing_ids' => 'required|array|min:1|max:20', 'listing_ids.*' => 'required|uuid|distinct',
            'shipping_method' => ['required', \Illuminate\Validation\Rule::in(array_merge(array_keys(config('checkout.shipping')),app()->environment(['local','testing'])?['CARRIER']:[]))],
            'shipping_quote_id'=>'required_if:shipping_method,CARRIER|nullable|uuid',
            'shipping_address'=>'required_if:shipping_method,CARRIER|array:name,phone,province,ward,address,province_id,ward_id',
            'shipping_address.name'=>'required_if:shipping_method,CARRIER|string|max:120',
            'shipping_address.phone'=>'required_if:shipping_method,CARRIER|string|max:30',
            'shipping_address.province'=>'required_if:shipping_method,CARRIER|string|max:120',
            'shipping_address.ward'=>'required_if:shipping_method,CARRIER|string|max:120',
            'shipping_address.address'=>'required_if:shipping_method,CARRIER|string|max:500',
            'shipping_address.province_id'=>'nullable|integer|min:1','shipping_address.ward_id'=>'nullable|integer|min:1',
            'reward_code' => 'nullable|string|max:40', 'use_wallet' => 'sometimes|boolean']);
        return $this->successResponse($checkout->benefits($request->user(), $data));
    }
    public function show(Request $request, string $id, CheckoutService $checkout) { $order=$checkout->show($request->user(), $id); $order->setAttribute('return_policy',app(\App\Services\OrderReturnService::class)->policy($order)); return $this->successResponse($order); }
    public function email(Request $request, string $id, CheckoutService $checkout, OrderMailService $mail)
    {
        $order = $checkout->show($request->user(), $id);
        abort_unless($order->contact_email, 422, 'Đơn cũ chưa có email nhận thông báo.');
        $mail->send($id, $order->status === 'PAID');
        return $this->successResponse($order->fresh());
    }
    public function sandbox(Request $request, string $id, CheckoutService $checkout)
    {
        $data = $request->validate(['transaction_id' => 'required|uuid']);
        return $this->successResponse($checkout->confirmSandbox($request->user(), $id, $data['transaction_id']));
    }
    public function reconcile(Request $request, string $id, PaymentService $payments)
    {
        $data = $request->validate(['bank_reference' => 'required|string|min:5|max:120', 'amount' => 'required|integer|min:1', 'confirmed' => 'accepted']);
        $order = Order::findOrFail($id);
        if ($order->payment_method !== 'BANKING' || ! in_array($order->status, ['PENDING_PAYMENT', 'EXPIRED', 'CANCELLED'])) throw ValidationException::withMessages(['payment' => ['Chỉ đối soát giao dịch chưa được ghi nhận của đơn chuyển khoản.']]);
        if ((int) $order->total_amount !== (int) $data['amount']) throw ValidationException::withMessages(['amount' => ['Số tiền đối soát không khớp tổng đơn hàng.']]);
        $txn = PaymentTransaction::whereHas('payment', fn ($q) => $q->where('order_id', $id))->where('provider', 'BANKING')->latest()->firstOrFail();
        if (\App\Models\PaymentCallback::where('idempotency_key', 'bank:'.$data['bank_reference'])->where('transaction_id', '!=', $txn->transaction_id)->exists()) throw ValidationException::withMessages(['bank_reference' => ['Mã giao dịch này đã được đối soát cho đơn khác.']]);
        return $this->successResponse($payments->handleCallback(['transaction_code' => $txn->transaction_code, 'amount' => $data['amount'], 'status' => 'SUCCESS', 'idempotency_key' => 'bank:'.$data['bank_reference'], 'bank_reference' => $data['bank_reference'], 'confirmed_by' => $request->user()->user_id]));
    }
}
