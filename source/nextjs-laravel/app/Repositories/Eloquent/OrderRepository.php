<?php

namespace App\Repositories\Eloquent;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentCallback;
use App\Models\PaymentTransaction;
use App\Models\Reservation;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderRepository implements OrderRepositoryInterface
{
    public function getOrCreateCart(string $userId): Cart
    {
        return Cart::with(['items.listing.deviceUnit.productModel'])->firstOrCreate(['user_id' => $userId]);
    }

    public function addItemToCart(string $cartId, string $listingId): void
    {
        CartItem::firstOrCreate([
            'cart_id' => $cartId,
            'listing_id' => $listingId,
        ], [
            'added_at' => now(),
        ]);
    }

    public function removeItemFromCart(string $cartId, string $listingId): void
    {
        CartItem::where('cart_id', $cartId)->where('listing_id', $listingId)->delete();
    }

    public function reserveListing(string $listingId, string $buyerId, int $minutes = 10): Reservation
    {
        return DB::transaction(function () use ($listingId, $buyerId, $minutes) {
            $this->releaseExpiredReservations();
            $listing = Listing::query()->whereKey($listingId)->lockForUpdate()->firstOrFail();
            $existing = Reservation::query()->where('listing_id', $listingId)
                ->where('status', 'ACTIVE')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($listing->status !== 'ACTIVE' || ($existing && $existing->buyer_id !== $buyerId)) {
                throw ValidationException::withMessages([
                    'reservation' => ['Thiết bị này đã được người khác giữ chỗ hoặc đặt mua'],
                ]);
            }

            $listing->update(['status' => 'RESERVED']);

            return $existing ?: Reservation::create([
                'listing_id' => $listingId,
                'buyer_id' => $buyerId,
                'expires_at' => now()->addMinutes($minutes),
                'status' => 'ACTIVE',
            ]);
        });
    }

    public function createOrder(string $buyerId, array $listingIds, float $totalAmount): Order
    {
        return DB::transaction(function () use ($buyerId, $listingIds, $totalAmount) {
            $this->releaseExpiredReservations();
            $lockedListings = collect($listingIds)->mapWithKeys(function (string $listingId) use ($buyerId) {
                $listing = Listing::with([
                    'deviceUnit.productModel.specifications',
                    'deviceUnit.identifiers',
                    'deviceUnit.passport',
                    'passportVersion',
                ])->whereKey($listingId)->lockForUpdate()->firstOrFail();

                $reservation = Reservation::query()
                    ->where('listing_id', $listingId)
                    ->where('status', 'ACTIVE')
                    ->where('expires_at', '>', now())
                    ->lockForUpdate()
                    ->first();

                if ($listing->status !== 'ACTIVE' && ! ($reservation && $reservation->buyer_id === $buyerId)) {
                    throw ValidationException::withMessages([
                        'reservation' => ['Thiết bị này đã được người khác giữ chỗ hoặc đặt mua'],
                    ]);
                }

                if ($reservation && $reservation->buyer_id !== $buyerId) {
                    throw ValidationException::withMessages([
                        'reservation' => ['Thiết bị này đã được người khác giữ chỗ hoặc đặt mua'],
                    ]);
                }
                if ($reservation?->order_id) throw ValidationException::withMessages(['reservation' => ['Thiết bị đã được giữ trong một đơn hàng. Hãy xử lý hoặc hủy đơn đó trước khi đặt lại.']]);

                if (! $reservation) {
                    Reservation::create([
                        'listing_id' => $listingId,
                        'buyer_id' => $buyerId,
                        'expires_at' => now()->addMinutes(10),
                        'status' => 'ACTIVE',
                    ]);
                }

                return [$listingId => $listing];
            });

            $snapshots = [];
            $order = Order::create([
                'buyer_id' => $buyerId,
                'total_amount' => $totalAmount,
                'status' => 'PENDING_PAYMENT',
            ]);

            foreach ($listingIds as $listingId) {
                $listing = $lockedListings->get($listingId);
                Reservation::where('listing_id', $listingId)->where('buyer_id', $buyerId)->where('status', 'ACTIVE')->whereNull('order_id')->update(['order_id' => $order->order_id]);
                $snapshot = $this->buildOrderSnapshot($listing);
                $snapshots[] = $snapshot;

                OrderItem::create([
                    'order_id' => $order->order_id,
                    'listing_id' => $listing->listing_id,
                    'price_at_purchase' => $listing->price,
                    'passport_version_id' => $listing->passport_version_id,
                    'product_name' => $snapshot['product_name'],
                    'device_passport_code' => $snapshot['device_passport_code'],
                    'unit_price' => $snapshot['unit_price'],
                    'serial_number' => $snapshot['serial_number'],
                    'grade' => $snapshot['grade'],
                    'specs_snapshot' => $snapshot['specs_snapshot'],
                ]);

                // Update listing status
                $listing->update(['status' => 'RESERVED']);
            }

            $order->update(['snapshot_data' => $snapshots]);

            // Create initial payment record
            Payment::create([
                'order_id' => $order->order_id,
                'total_amount' => $totalAmount,
                'status' => 'PENDING',
            ]);

            return $order->load(['items.listing', 'payments']);
        });
    }

    public function releaseExpiredReservations(): void
    {
        $expired = Reservation::query()->expired()->get();
        foreach ($expired as $reservation) {
            DB::transaction(function () use ($reservation) {
                $listing = Listing::whereKey($reservation->listing_id)->lockForUpdate()->first();
                $fresh = Reservation::whereKey($reservation->reservation_id)->expired()->first();
                if (! $fresh) return;
                $fresh->update(['status' => 'EXPIRED']);
                if ($listing?->status === 'RESERVED' && ! Reservation::where('listing_id', $listing->listing_id)->active()->exists()) $listing->update(['status' => 'ACTIVE']);
            }, 3);
        }
        Order::where('status', 'PENDING_PAYMENT')->whereHas('reservations', fn ($q) => $q->where('status', 'EXPIRED'))
            ->whereDoesntHave('reservations', fn ($q) => $q->where('status', 'ACTIVE')->where('expires_at', '>', now()))
            ->update(['status' => 'EXPIRED']);
        $expired = Order::where('status', 'EXPIRED')->where(fn ($q) => $q->whereNotNull('learning_reward_id')->orWhere(fn ($w) => $w->where('wallet_applied', '>', 0)->whereDoesntHave('walletEntries', fn ($e) => $e->where('type', 'CHECKOUT_REFUND'))))->pluck('order_id');
        foreach ($expired as $id) DB::transaction(function () use ($id) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'EXPIRED') return;
            app(\App\Services\LearningService::class)->restore($id);
            app(\App\Services\WalletCheckoutService::class)->refund($order, 'expired:'.$id);
        });
    }

    private function buildOrderSnapshot(Listing $listing): array
    {
        $passportData = $listing->passportVersion?->snapshot_data ?? [];
        $identifier = $listing->deviceUnit?->identifiers?->first();
        $specifications = $listing->deviceUnit?->productModel?->specifications
            ?->map(fn ($specification) => $specification->only([
                'ram_gb', 'storage_gb', 'color',
            ]))->values()->all() ?? [];

        return [
            'unit_price' => $listing->price,
            'product_name' => $listing->title ?: $listing->deviceUnit?->productModel?->model_name,
            'device_passport_code' => $passportData['device_passport_code']
                ?? $passportData['passport_code']
                ?? $listing->deviceUnit?->passport?->passport_id,
            'serial_number' => $identifier?->serial_number,
            'grade' => $listing->grade_code,
            'specs_snapshot' => $passportData['specs']
                ?? $passportData['specifications']
                ?? $specifications,
        ];
    }

    public function getUserOrders(string $buyerId): Collection
    {
        $this->releaseExpiredReservations();
        return Order::with(['items.listing.deviceUnit.productModel', 'payments.transactions', 'fulfillment', 'cancellation'])
            ->where('buyer_id', $buyerId)
            ->latest()
            ->get();
    }

    public function getAllOrders(): Collection
    {
        return Order::with(['buyer', 'items.listing.deviceUnit.productModel', 'payments.transactions'])
            ->latest()
            ->get();
    }

    public function findOrderById(string $orderId): ?Order
    {
        return Order::with(['items.listing.deviceUnit.productModel', 'payments.transactions.callbacks', 'buyer'])
            ->find($orderId);
    }

    public function findTransactionByCode(string $code): ?PaymentTransaction
    {
        return PaymentTransaction::with(['payment.order.items.listing.deviceUnit', 'callbacks'])
            ->where('transaction_code', $code)
            ->orWhere('transaction_id', $code)
            ->first();
    }

    public function publishDeviceUnit(string $deviceUnitId, array $data = []): Listing
    {
        return DB::transaction(function () use ($deviceUnitId, $data) {
            $deviceUnit = DeviceUnit::with(['passport.versions', 'productModel'])->lockForUpdate()->findOrFail($deviceUnitId);

            if ($deviceUnit->physical_status !== 'IN_STOCK') {
                throw ValidationException::withMessages([
                    'device_unit' => ['Thiết bị không ở trạng thái sẵn sàng trong kho (IN_STOCK) để đăng bán.'],
                ]);
            }

            if (! $deviceUnit->passport) {
                throw ValidationException::withMessages([
                    'passport' => ['Thiết bị chưa được cấp Device Passport.'],
                ]);
            }

            $passportVersion = $deviceUnit->passport->versions()->latest('version_number')->first();
            if (! $passportVersion) {
                throw ValidationException::withMessages([
                    'passport' => ['Device Passport chưa có phiên bản snapshot.'],
                ]);
            }

            $title = $data['title'] ?? ($deviceUnit->productModel?->model_name ?? 'Smartphone');
            $price = isset($data['price']) ? (float) $data['price'] : 12000000.0;

            $listing = Listing::where('device_unit_id', $deviceUnit->device_unit_id)->first();
            if ($listing) {
                $listing->update([
                    'passport_version_id' => $passportVersion->version_id,
                    'title' => $title,
                    'price' => $price,
                    'status' => 'ACTIVE',
                    'image_url' => $data['image_url'] ?? $listing->image_url,
                    'description' => $data['description'] ?? $listing->description,
                ]);
            } else {
                $listing = Listing::create([
                    'device_unit_id' => $deviceUnit->device_unit_id,
                    'passport_version_id' => $passportVersion->version_id,
                    'title' => $title,
                    'price' => $price,
                    'status' => 'ACTIVE',
                    'image_url' => $data['image_url'] ?? null,
                    'description' => $data['description'] ?? null,
                ]);
            }

            $deviceUnit->update(['physical_status' => 'AVAILABLE']);

            return $listing->fresh(['deviceUnit.productModel', 'passportVersion']);
        });
    }

    public function createPaymentTransaction(string $orderId, string $provider = 'MOMO'): array
    {
        $this->releaseExpiredReservations();
        return DB::transaction(function () use ($orderId, $provider) {
            $order = Order::with(['items.listing.deviceUnit', 'payments'])->whereKey($orderId)->lockForUpdate()->firstOrFail();

            if ($order->status === 'PAID' || $order->payment_method === 'COD') {
                throw ValidationException::withMessages([
                    'order' => ['Đơn hàng này đã được thanh toán thành công trước đó.'],
                ]);
            }

            if (in_array($order->status, ['EXPIRED', 'CANCELLED'], true)) {
                throw ValidationException::withMessages([
                    'order' => ['Đơn hàng đã hết hạn hoặc bị hủy, không thể tiếp tục thanh toán.'],
                ]);
            }

            // Verify active reservations
            $listingIds = $order->items->pluck('listing_id')->toArray();
            $activeCount = Reservation::whereIn('listing_id', $listingIds)
                ->where(fn ($q) => $q->where('order_id', $orderId)->orWhereNull('order_id'))
                ->where('buyer_id', $order->buyer_id)
                ->where('status', 'ACTIVE')
                ->where('expires_at', '>', now())
                ->count();

            if ($activeCount < count($listingIds)) {
                $order->update(['status' => 'EXPIRED']);
                throw ValidationException::withMessages([
                    'order' => ['Thời gian giữ chỗ thiết bị (10 phút) đã hết hạn. Đơn hàng đã bị hủy.'],
                ]);
            }

            $payment = Payment::firstOrCreate(
                ['order_id' => $order->order_id],
                ['total_amount' => $order->total_amount, 'status' => 'PENDING']
            );

            if ($order->payment_method) {
                if (! $order->shipping_address) throw ValidationException::withMessages(['order' => ['Thiếu địa chỉ nhận hàng. Vui lòng liên hệ hỗ trợ.']]);
                $provider = $order->payment_method;
                if ($provider === 'SANDBOX' && ! \App\Services\CheckoutService::sandbox()) throw ValidationException::withMessages(['payment' => ['Chế độ thử nghiệm đã tắt.']]);
                if ($provider === 'BANKING' && ! \App\Services\CheckoutService::bankCheckoutReady()) throw ValidationException::withMessages(['payment' => ['Chuyển khoản đang tạm ngưng. Vui lòng thử lại sau.']]);
            } elseif (! \App\Services\CheckoutService::sandbox()) {
                throw ValidationException::withMessages(['payment' => ['Đơn cũ chưa có thông tin nhận hàng. Hãy hủy đơn và đặt lại.']]);
            }
            $transaction = $payment->transactions()->where('provider', strtoupper($provider))->where('status', 'PENDING')->latest()->first();
            $txnCode = $transaction?->transaction_code ?? 'TXN-'.strtoupper(Str::random(12));
            $transaction ??= PaymentTransaction::create([
                'payment_id' => $payment->payment_id,
                'transaction_code' => $txnCode,
                'provider' => strtoupper($provider),
                'amount' => $order->total_amount,
                'status' => 'PENDING',
            ]);

            $paymentUrl = rtrim(config('checkout.frontend_url'), '/')."/orders/{$order->order_id}";
            $qrCode = "RELOOP_PAY|{$txnCode}|{$order->total_amount}|".strtoupper($provider);
            $memo = 'RL'.substr(str_replace('-', '', $transaction->transaction_id), -20);
            if ($order->payment_method === 'SANDBOX') $qrCode = $paymentUrl;
            if ($order->payment_method === 'BANKING') $qrCode = \App\Services\VietQrPayload::make(config('checkout.bank_bin'), config('checkout.bank_account'), (int) $order->total_amount, $memo);
            $expires = Reservation::where('order_id', $orderId)->where('status', 'ACTIVE')->min('expires_at')
                ?? Reservation::whereIn('listing_id', $listingIds)->where('buyer_id', $order->buyer_id)->where('status', 'ACTIVE')->min('expires_at');

            return [
                'order_id' => $order->order_id,
                'payment_id' => $payment->payment_id,
                'transaction_id' => $transaction->transaction_id,
                'transaction_code' => $txnCode,
                'provider' => strtoupper($provider),
                'amount' => (float) $order->total_amount,
                'payment_url' => $paymentUrl,
                'qr_code' => $qrCode,
                'expires_at' => $expires ? \Illuminate\Support\Carbon::parse($expires)->toIso8601String() : null,
                'is_sandbox' => $order->payment_method === 'SANDBOX',
                'automatic_confirmation' => $order->payment_method === 'BANKING' && \App\Services\CheckoutService::automaticBanking(),
                'transfer_reference' => $memo,
                'bank' => $order->payment_method === 'BANKING' ? ['name' => config('checkout.bank_name'), 'bin' => config('checkout.bank_bin'), 'account' => config('checkout.bank_account'), 'account_name' => config('checkout.bank_account_name')] : null,
            ];
        });
    }

    public function processPaymentCallback(array $payload): array
    {
        return DB::transaction(function () use ($payload) {
            $txnIdentifier = $payload['transaction_code'] ?? $payload['transaction_id'] ?? null;
            $idempotencyKey = $payload['idempotency_key'] ?? ($txnIdentifier ? ($txnIdentifier.':'.($payload['status'] ?? 'SUCCESS')) : null);

            if (! $txnIdentifier && ! empty($payload['order_id'])) {
                $payment = Payment::where('order_id', $payload['order_id'])->first();
                $transaction = $payment?->transactions()->latest()->first();
                $txnIdentifier = $transaction?->transaction_code;
            }

            $identified = PaymentTransaction::where('transaction_code', $txnIdentifier)->orWhere('transaction_id', $txnIdentifier)->first();
            if (! $identified) throw ValidationException::withMessages(['transaction' => ['Không tìm thấy thông tin giao dịch thanh toán.']]);
            // Cancellation, payment URL creation and payment success lock the order first.
            $order = Order::whereKey($identified->payment->order_id)->lockForUpdate()->firstOrFail();
            $transaction = PaymentTransaction::with(['payment'])
                ->where('transaction_code', $txnIdentifier)
                ->orWhere('transaction_id', $txnIdentifier)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                throw ValidationException::withMessages([
                    'transaction' => ['Không tìm thấy thông tin giao dịch thanh toán.'],
                ]);
            }

            $payment = $transaction->payment;

            if (isset($payload['amount']) && (int) $payload['amount'] !== (int) $transaction->amount) throw ValidationException::withMessages(['amount' => ['Số tiền thanh toán không khớp giao dịch.']]);

            // 1. DUPLICATE CALLBACK (Idempotency Key Check)
            $existingCallback = PaymentCallback::where('idempotency_key', $idempotencyKey)->first();

            if ($existingCallback || $order->status === 'PAID' || in_array($transaction->status, ['SUCCESS', 'REFUND_PENDING', 'REFUNDED'], true)) {
                return [
                    'is_duplicate' => true,
                    'idempotency_key' => $idempotencyKey,
                    'order_id' => $order->order_id,
                    'order_status' => $order->status,
                    'payment_status' => $payment->status,
                    'message' => 'Giao dịch đã được xử lý trước đó (Idempotent Callback).',
                ];
            }

            $callbackStatus = strtoupper((string) ($payload['status'] ?? 'SUCCESS'));

            if ($callbackStatus !== 'SUCCESS' && $callbackStatus !== 'PAID') {
                PaymentCallback::create([
                    'transaction_id' => $transaction->transaction_id,
                    'idempotency_key' => $idempotencyKey,
                    'payload' => $payload,
                    'processed_at' => now(),
                    'status' => 'FAILED',
                ]);
                $transaction->update(['status' => 'FAILED']);
                if ($order->status !== 'CANCELLED') $payment->update(['status' => 'FAILED']);

                return [
                    'is_duplicate' => false,
                    'order_id' => $order->order_id,
                    'order_status' => $order->status,
                    'payment_status' => 'FAILED',
                    'message' => 'Giao dịch thanh toán thất bại từ cổng thanh toán.',
                ];
            }

            // 2. LATE PAYMENT (Overdue Reservation / Device Conflict)
            $isConflict = false;

            if (in_array($order->status, ['EXPIRED', 'CANCELLED'], true)) {
                $isConflict = true;
            }

            foreach ($order->items()->orderBy('listing_id')->get() as $item) {
                $listing = Listing::whereKey($item->listing_id)->lockForUpdate()->first();
                $reservation = Reservation::where('listing_id', $item->listing_id)
                    ->where(fn ($q) => $q->where('order_id', $order->order_id)->orWhereNull('order_id'))
                    ->where('buyer_id', $order->buyer_id)
                    ->where('status', 'ACTIVE')
                    ->where('expires_at', '>', now())
                    ->first();

                if (! $reservation || $listing->status === 'SOLD') {
                    $isConflict = true;
                    break;
                }

                $anotherBuyerReservation = Reservation::where('listing_id', $item->listing_id)
                    ->where('buyer_id', '!=', $order->buyer_id)
                    ->where('status', 'ACTIVE')
                    ->where('expires_at', '>', now())
                    ->exists();

                if ($anotherBuyerReservation || $listing->status === 'ACTIVE') {
                    $isConflict = true;
                    break;
                }
            }

            if ($isConflict) {
                if ($order->status === 'PENDING_PAYMENT') {
                    $order->update(['status' => 'EXPIRED']);
                }

                $transaction->update(['status' => 'REFUND_PENDING']);
                $payment->update(['status' => 'REFUND_PENDING']);
                if ($order->status === 'CANCELLED') app(\App\Services\OrderCancellationService::class)->latePayment($order, $transaction);

                PaymentCallback::create([
                    'transaction_id' => $transaction->transaction_id,
                    'idempotency_key' => $idempotencyKey,
                    'payload' => array_merge($payload, [
                        'edge_case' => $order->status === 'CANCELLED' ? 'PAYMENT_AFTER_CANCELLATION' : 'LATE_PAYMENT_OVERDUE_RESERVATION',
                        'refund_reason' => 'Thanh toán đến sau khi đơn hủy, hết hạn hoặc thiết bị không còn được giữ cho đơn này.',
                    ]),
                    'processed_at' => now(),
                    'status' => 'REFUND_PENDING',
                ]);

                return [
                    'is_duplicate' => false,
                    'action' => 'REFUND_PENDING',
                    'reason' => 'LATE_PAYMENT_DEVICE_RELEASED',
                    'order_id' => $order->order_id,
                    'order_status' => $order->status,
                    'payment_status' => 'REFUND_PENDING',
                    'message' => 'Thanh toán cần được đối soát hoàn tiền; đơn hủy hoặc hết hạn không được khôi phục.',
                ];
            }

            // 3. SUCCESSFUL NORMAL PAYMENT
            PaymentCallback::create([
                'transaction_id' => $transaction->transaction_id,
                'idempotency_key' => $idempotencyKey,
                'payload' => $payload,
                'processed_at' => now(),
                'status' => 'PROCESSED',
            ]);

            $transaction->update(['status' => 'SUCCESS']);
            $payment->update(['status' => 'PAID']);
            $order->update(['status' => 'PAID']);

            foreach ($order->items as $item) {
                $listing = Listing::with('deviceUnit')->find($item->listing_id);
                if ($listing) {
                    $listing->update(['status' => 'SOLD']);
                    $listing->deviceUnit?->update([
                        'physical_status' => 'SOLD',
                        'ownership_status' => 'CUSTOMER',
                    ]);
                }

                Reservation::where('listing_id', $item->listing_id)
                    ->where('buyer_id', $order->buyer_id)
                    ->where(fn ($q) => $q->where('order_id', $order->order_id)->orWhereNull('order_id'))
                    ->where('status', 'ACTIVE')
                    ->update(['status' => 'COMPLETED']);
            }

            return [
                'is_duplicate' => false,
                'order_id' => $order->order_id,
                'order_status' => 'PAID',
                'payment_status' => 'PAID',
                'message' => 'Thanh toán đơn hàng thành công.',
            ];
        });
    }
}
