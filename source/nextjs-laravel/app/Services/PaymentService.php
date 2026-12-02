<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        protected OrderRepositoryInterface $orderRepository
    ) {}

    /**
     * Create sandbox payment transaction and generate checkout URL/QR for reserved order.
     */
    public function createPaymentUrl(string $orderId, string $userId, string $provider = 'MOMO'): array
    {
        $order = $this->orderRepository->findOrderById($orderId);
        if (! $order) {
            throw ValidationException::withMessages([
                'order' => ['Không tìm thấy thông tin đơn hàng.'],
            ]);
        }

        // Authorization check: buyer must own order or user is admin
        if ($order->buyer_id !== $userId) {
            $user = User::find($userId);
            $isAdmin = $user && $user->roles()->where('role_code', 'ADMIN')->exists();
            if (! $isAdmin) {
                throw ValidationException::withMessages([
                    'auth' => ['Bạn không có quyền thực hiện thanh toán cho đơn hàng này.'],
                ]);
            }
        }

        return $this->orderRepository->createPaymentTransaction($orderId, $provider);
    }

    /**
     * Process gateway callback handling idempotency and late payment conflicts.
     */
    public function handleCallback(array $payload): array
    {
        $result = $this->orderRepository->processPaymentCallback($payload);
        if (($result['order_status'] ?? null) === 'PAID' && ($result['payment_status'] ?? null) === 'PAID') app(OrderMailService::class)->send($result['order_id'], true);
        return $result;
    }
}
