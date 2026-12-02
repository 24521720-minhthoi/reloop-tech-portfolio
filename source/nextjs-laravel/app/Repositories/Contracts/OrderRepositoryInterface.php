<?php

namespace App\Repositories\Contracts;

use App\Models\Cart;
use App\Models\Listing;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Collection;

interface OrderRepositoryInterface
{
    public function getOrCreateCart(string $userId): Cart;

    public function addItemToCart(string $cartId, string $listingId): void;

    public function removeItemFromCart(string $cartId, string $listingId): void;

    public function reserveListing(string $listingId, string $buyerId, int $minutes = 10): Reservation;

    public function createOrder(string $buyerId, array $listingIds, float $totalAmount): Order;

    public function releaseExpiredReservations(): void;

    public function getUserOrders(string $buyerId): Collection;

    public function getAllOrders(): Collection;

    public function findOrderById(string $orderId): ?Order;

    public function publishDeviceUnit(string $deviceUnitId, array $data = []): Listing;

    public function createPaymentTransaction(string $orderId, string $provider = 'MOMO'): array;

    public function processPaymentCallback(array $payload): array;

    public function findTransactionByCode(string $code): ?PaymentTransaction;
}
