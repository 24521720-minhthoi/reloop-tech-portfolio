<?php
namespace App\Services;

use App\Models\{Cart, LearningReward, Listing, Order, PaymentTransaction, Reservation, User, WalletAccount};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public static function sandbox(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('checkout.sandbox')
            && !(config('sepay.enabled') && config('sepay.mode') === 'live');
    }

    public static function bankReady(): bool
    {
        return (bool) (preg_match('/^[0-9]{6}$/', (string) config('checkout.bank_bin')) && preg_match('/^[0-9]{6,19}$/', (string) config('checkout.bank_account')) && config('checkout.bank_account_name'));
    }

    public function options(): array
    {
        return [
            'shipping' => collect(config('checkout.shipping'))->map(fn ($option, $code) => ['code' => $code] + $option)->values(),
            'payment_methods' => array_values(array_filter([
                ['code' => 'COD', 'name' => 'Thanh toán khi nhận hàng', 'description' => 'Trả tiền cho nhân viên giao hàng khi nhận thiết bị.'],
                self::bankCheckoutReady() ? ['code' => 'BANKING', 'name' => 'Chuyển khoản ngân hàng / VietQR', 'description' => self::automaticBanking() ? 'Chuyển khoản thật. SePay tự xác nhận khi ReLoop nhận đúng số tiền và nội dung.' : 'Quét QR, chuyển đúng số tiền và nội dung; ReLoop đối soát trước khi giao.'] : null,
                self::sandbox() ? ['code' => 'SANDBOX', 'name' => 'Thanh toán QR thử nghiệm', 'description' => 'Dùng để kiểm thử đồ án. Không chuyển tiền thật.'] : null,
            ])),
            'mail_preview_url' => app()->environment('local') ? config('checkout.mail_preview_url') : null,
            'carrier'=>app(CarrierShippingService::class)->options(),
        ];
    }

    public static function automaticBanking(): bool
    {
        return config('sepay.enabled') && config('sepay.mode') === 'live'
            && filled(config('sepay.api_key')) && self::bankReady();
    }

    public static function bankCheckoutReady(): bool
    {
        return self::bankReady() && !(config('sepay.enabled') && config('sepay.mode') === 'live' && !config('sepay.live_checkout'));
    }

    public function benefits(User $buyer, array $data): array
    {
        $ids = $data['listing_ids'];
        $cart = Cart::with('items')->where('user_id', $buyer->user_id)->first();
        $cartIds = $cart?->items->pluck('listing_id')->all() ?? [];
        if (array_diff($ids, $cartIds)) throw ValidationException::withMessages(['listing_ids' => ['Hãy chọn sản phẩm đang có trong giỏ hàng của bạn.']]);
        $listings = Listing::whereIn('listing_id', $ids)->get();
        if ($listings->count() !== count($ids) || $listings->contains(fn ($item) => !in_array($item->status, ['ACTIVE', 'RESERVED'], true))) throw ValidationException::withMessages(['listing_ids' => ['Sản phẩm đã thay đổi trạng thái. Vui lòng kiểm tra lại giỏ hàng.']]);
        $subtotal = (int)$listings->sum('price');
        $fee = $data['shipping_method']==='CARRIER'?(int)app(CarrierShippingService::class)->checkoutQuote($buyer,$data,false)->fee:(int)config('checkout.shipping.'.$data['shipping_method'].'.fee');
        $learning = app(LearningService::class);
        $rewards = LearningReward::where('user_id', $buyer->user_id)->where('kind', 'SHIPPING')->latest()->limit(100)->get();
        $vouchers = $rewards->map(function ($reward) use ($learning, $subtotal, $fee) {
            $reason = $learning->ineligible($reward, $subtotal, $fee);
            return $reward->only(['id', 'code', 'amount', 'status', 'expires_at']) + ['eligible' => !$reason, 'reason' => $reason, 'discount' => $reason ? 0 : min((int)$reward->amount, $fee)];
        })->sortByDesc('discount')->values();
        $code = strtoupper(trim($data['reward_code'] ?? ''));
        $selected = $code ? LearningReward::where('user_id', $buyer->user_id)->where('code', $code)->first() : null;
        $reason = $code ? $learning->ineligible($selected, $subtotal, $fee) : null;
        $shippingDiscount = $selected && !$reason ? min((int)$selected->amount, $fee) : 0;
        $balance = (int)(WalletAccount::where('user_id', $buyer->user_id)->value('balance') ?? 0);
        $wallet = !empty($data['use_wallet']) ? min($balance, $subtotal) : 0;
        return ['subtotal' => $subtotal, 'shipping_fee' => $fee, 'shipping_discount' => $shippingDiscount,
            'wallet_balance' => $balance, 'wallet_applied' => $wallet, 'total_amount' => $subtotal + $fee - $shippingDiscount - $wallet,
            'minimum_order' => (int)config('learning.minimum_order'), 'selected_code' => $code, 'selected_error' => $reason,
            'recommended_code' => $vouchers->firstWhere('eligible', true)['code'] ?? null, 'vouchers' => $vouchers];
    }

    public function create(User $buyer, array $data): Order
    {
        $hash = hash('sha256', json_encode(collect($data)->except('checkout_key')->all(), JSON_UNESCAPED_UNICODE));
        $order = DB::transaction(function () use ($buyer, $data, $hash) {
            // Serialize retries for a buyer before reserving a device or creating a second order.
            User::whereKey($buyer->user_id)->lockForUpdate()->firstOrFail();
            $existing = Order::where('buyer_id', $buyer->user_id)->where('checkout_key', $data['checkout_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->checkout_hash, $hash), 409, 'Thông tin đặt hàng đã thay đổi. Vui lòng tải lại trang trước khi đặt lại.');
                return $existing;
            }
            if ($data['payment_method'] === 'SANDBOX' && ! self::sandbox()) throw ValidationException::withMessages(['payment_method' => ['Thanh toán thử nghiệm không được bật trên môi trường này.']]);
            if ($data['payment_method'] === 'BANKING' && ! self::bankCheckoutReady()) throw ValidationException::withMessages(['payment_method' => ['Chuyển khoản đang tạm ngưng. Vui lòng chọn COD hoặc thử lại sau.']]);
            $quote=$data['shipping_method']==='CARRIER'?app(CarrierShippingService::class)->checkoutQuote($buyer,$data):null;
            $order = app(BuyerService::class)->checkout($buyer->user_id, $data['listing_ids']);
            $fee = $quote?(int)$quote->fee:(int) config('checkout.shipping.'.$data['shipping_method'].'.fee');
            if($quote)$order->shipping_quote_id=$quote->id;
            $subtotal = (int) $order->total_amount;
            $reward = !empty($data['reward_code']) ? app(LearningService::class)->reserve($buyer, $data['reward_code'], $order->order_id, $subtotal, $fee) : ['shipping_discount'=>0];
            $wallet = app(WalletCheckoutService::class)->debit($order, (bool)($data['use_wallet'] ?? false), $subtotal);
            $total = $subtotal + $fee - $reward['shipping_discount'] - $wallet;
            if($quote?->mode==='ghn_staging'&&$data['payment_method']==='COD'&&$total>50000000)throw ValidationException::withMessages(['payment_method'=>['GHN staging hỗ trợ COD tối đa 50.000.000₫. Tách đơn hàng hoặc chọn phương thức thanh toán khác.']]);
            if ((isset($data['expected_total']) && (int)$data['expected_total'] !== $total) || (isset($data['expected_wallet_applied']) && (int)$data['expected_wallet_applied'] !== $wallet)) throw ValidationException::withMessages(['benefits' => ['Giá hoặc ưu đãi đã thay đổi. Kiểm tra lại tổng thanh toán trước khi đặt hàng.']]);
            $expires = Reservation::where('order_id', $order->order_id)->min('expires_at');
            $order->fill(collect($data)->only(['shipping_address', 'contact_email', 'customer_note', 'shipping_method', 'payment_method', 'checkout_key'])->all());
            $order->fill($reward + ['wallet_applied' => $wallet, 'subtotal' => $subtotal, 'shipping_fee' => $fee, 'total_amount' => $total, 'checkout_hash' => $hash, 'payment_expires_at' => $expires]);
            if ($total === 0) $order->payment_method = 'WALLET';
            if ($total > 0 && $data['payment_method'] === 'COD') {
                $order->status = 'CONFIRMED';
                $order->payment_expires_at = null;
                // Keep stock unavailable for COD without an expiring payment hold.
                Reservation::where('order_id', $order->order_id)->update(['status' => 'CONFIRMED']);
            }
            $order->save();
            $order->payments()->update(['total_amount' => $order->total_amount]);
            if ($total === 0) {
                $transaction = $order->payments()->firstOrFail()->transactions()->create(['transaction_code' => 'WALLET-'.strtoupper(\Illuminate\Support\Str::random(12)), 'provider' => 'WALLET', 'amount' => 0, 'status' => 'PENDING']);
                app(\App\Repositories\Contracts\OrderRepositoryInterface::class)->processPaymentCallback(['transaction_id' => $transaction->transaction_id, 'amount' => 0, 'status' => 'SUCCESS', 'idempotency_key' => 'wallet-checkout:'.$order->order_id]);
            }
            return $order;
        }, 3);
        app(OrderMailService::class)->send($order->order_id);
        if ($order->fresh()->status === 'PAID') app(OrderMailService::class)->send($order->order_id, true);
        return $order->fresh(['items', 'payments.transactions', 'fulfillment', 'cancellation']);
    }

    public function show(User $buyer, string $id): Order
    {
        app(\App\Repositories\Contracts\OrderRepositoryInterface::class)->releaseExpiredReservations();
        $order = Order::with(['items', 'payments.transactions', 'fulfillment', 'cancellation'])->findOrFail($id);
        abort_unless($order->buyer_id === $buyer->user_id, 403);
        if ($order->status === 'PENDING_PAYMENT') {
            $expires = $order->payment_expires_at ?? Reservation::where('order_id', $id)->min('expires_at');
            if ($expires && now()->gte($expires)) {
                // Conditional update cannot overwrite a payment/cancellation racing this read.
                Order::whereKey($id)->where('status', 'PENDING_PAYMENT')->update(['status' => 'EXPIRED']);
                $order->refresh();
            }
        }
        return $order;
    }

    public function confirmSandbox(User $buyer, string $id, string $transactionId): array
    {
        abort_unless(self::sandbox(), 404);
        $order = $this->show($buyer, $id);
        $txn = PaymentTransaction::whereKey($transactionId)->where('provider', 'SANDBOX')->whereHas('payment', fn ($q) => $q->where('order_id', $id))->firstOrFail();
        if ($order->status !== 'PAID' && $order->status !== 'PENDING_PAYMENT') throw ValidationException::withMessages(['order' => ['Đơn đã hết hạn hoặc bị hủy, không thể mô phỏng thanh toán.']]);
        return app(PaymentService::class)->handleCallback(['transaction_code' => $txn->transaction_code, 'amount' => (int) $txn->amount, 'status' => 'SUCCESS', 'idempotency_key' => 'sandbox:'.$txn->transaction_id]);
    }
}
