<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\TradeInRequest;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TradeInRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class BuyerService
{
    public function __construct(
        protected CatalogRepositoryInterface $catalogRepository,
        protected OrderRepositoryInterface $orderRepository,
        protected TradeInRepositoryInterface $tradeInRepository
    ) {}

    public function getMarketplaceListings(): Collection
    {
        $this->orderRepository->releaseExpiredReservations();

        return $this->catalogRepository->getActiveListings();
    }

    public function getListingDetails(string $listingId): Listing
    {
        $listing = $this->catalogRepository->findListingById($listingId);
        if (! $listing) {
            throw ValidationException::withMessages(['listing' => ['Sản phẩm niêm yết không tồn tại.']]);
        }

        return $listing;
    }

    public function getCart(string $userId): Cart
    {
        return $this->orderRepository->getOrCreateCart($userId);
    }

    public function addToCart(string $userId, string $listingId): void
    {
        $cart = $this->orderRepository->getOrCreateCart($userId);
        $listing = Listing::findOrFail($listingId);

        if ($listing->status !== 'ACTIVE') {
            throw ValidationException::withMessages(['listing' => ['Sản phẩm hiện không khả dụng để thêm vào giỏ hàng.']]);
        }

        $this->orderRepository->addItemToCart($cart->cart_id, $listingId);
    }

    public function removeFromCart(string $userId, string $listingId): void
    {
        $cart = $this->orderRepository->getOrCreateCart($userId);
        $this->orderRepository->removeItemFromCart($cart->cart_id, $listingId);
    }

    public function reserveDevice(string $userId, string $listingId): Reservation
    {
        return $this->orderRepository->reserveListing($listingId, $userId, 10);
    }

    public function checkout(string $userId, array $listingIds): Order
    {
        $this->orderRepository->releaseExpiredReservations();
        $listings = Listing::whereIn('listing_id', $listingIds)->get();

        if ($listings->isEmpty()) {
            throw ValidationException::withMessages(['listings' => ['Danh sách sản phẩm thanh toán trống.']]);
        }

        $totalAmount = $listings->sum('price');
        $order = $this->orderRepository->createOrder($userId, $listingIds, (float) $totalAmount);

        $cart = $this->orderRepository->getOrCreateCart($userId);
        foreach ($listingIds as $id) {
            $this->orderRepository->removeItemFromCart($cart->cart_id, $id);
        }

        return $order;
    }

    public function getOrders(string $userId): Collection
    {
        return $this->orderRepository->getUserOrders($userId);
    }

    public function payOrder(string $orderId, string $userId, string $provider = 'MOMO'): array
    {
        $order = $this->orderRepository->findOrderById($orderId);
        if (! $order) {
            throw ValidationException::withMessages(['order' => ['Không tìm thấy thông tin đơn hàng.']]);
        }
        if ($order->buyer_id !== $userId) {
            throw ValidationException::withMessages(['auth' => ['Bạn không có quyền thực hiện thanh toán cho đơn hàng này.']]);
        }

        return $this->orderRepository->createPaymentTransaction($orderId, $provider);
    }

    public function createTradeInRequest(string $userId, array $data): TradeInRequest
    {
        return $this->tradeInRepository->createTradeInRequest($userId, $data);
    }

    public function respondToTradeIn(string $userId, string $identifier, string $decision, ?string $reason = null, array $returnDetails = [], ?string $expectedValuationId = null): array
    {
        $result = $this->tradeInRepository->respondToValuation($identifier, $decision, $userId, $reason, $returnDetails, $expectedValuationId);
        if (isset($result['payout'])) app(TradeInPayoutMailService::class)->send($result['payout']->payout_id);
        return $result;
    }

    public function getTradeInDetail(string $userId, string $requestId): TradeInRequest
    {
        $tradeIn = $this->tradeInRepository->findRequestById($requestId);
        if (! $tradeIn) {
            throw ValidationException::withMessages(['trade_in' => ['Không tìm thấy yêu cầu thu mua.']]);
        }

        if ($tradeIn->user_id !== $userId) {
            throw ValidationException::withMessages(['auth' => ['Bạn không có quyền truy cập yêu cầu này.']]);
        }

        return $tradeIn;
    }
}
