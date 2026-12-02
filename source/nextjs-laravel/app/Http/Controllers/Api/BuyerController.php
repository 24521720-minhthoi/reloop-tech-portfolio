<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BuyerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BuyerController extends Controller
{
    public function __construct(
        protected BuyerService $buyerService
    ) {}

    /**
     * Get marketplace listings.
     * GET /api/buyer/listings
     */
    public function listings(): JsonResponse
    {
        $listings = $this->buyerService->getMarketplaceListings();

        return $this->successResponse($listings, 'Lấy danh sách thiết bị niêm yết thành công.');
    }

    /**
     * Get listing details with digital passport.
     * GET /api/buyer/listings/{listingId}
     */
    public function showListing(string $listingId): JsonResponse
    {
        $listing = $this->buyerService->getListingDetails($listingId);

        return $this->successResponse($listing, 'Lấy chi tiết thiết bị niêm yết thành công.');
    }

    /**
     * View user shopping cart.
     * GET /api/buyer/cart
     */
    public function getCart(Request $request): JsonResponse
    {
        $cart = $this->buyerService->getCart($request->user()->user_id);

        return $this->successResponse($cart, 'Lấy thông tin giỏ hàng thành công.');
    }

    /**
     * Add listing to cart.
     * POST /api/buyer/cart/add
     */
    public function addToCart(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => 'required|uuid|exists:listings,listing_id',
        ]);

        $this->buyerService->addToCart($request->user()->user_id, $data['listing_id']);

        return $this->successResponse(null, 'Đã thêm thiết bị vào giỏ hàng.');
    }

    /**
     * Remove listing from cart.
     * POST /api/buyer/cart/remove
     */
    public function removeFromCart(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => 'required|uuid|exists:listings,listing_id',
        ]);

        $this->buyerService->removeFromCart($request->user()->user_id, $data['listing_id']);

        return $this->successResponse(null, 'Đã xóa thiết bị khỏi giỏ hàng.');
    }

    /**
     * Hold / reserve a device unit for 10 minutes.
     * POST /api/buyer/listings/{listingId}/reserve
     */
    public function reserve(Request $request, string $listingId): JsonResponse
    {
        try {
            $reservation = $this->buyerService->reserveDevice($request->user()->user_id, $listingId);
        } catch (ValidationException $exception) {
            return $this->errorResponse(
                $exception->errors()['reservation'][0] ?? 'Thiết bị này đã được người khác giữ chỗ hoặc đặt mua',
                $exception->errors(),
                409
            );
        }

        return $this->successResponse($reservation, 'Giữ chỗ thiết bị thành công (Hiệu lực: 10 phút).', 201);
    }

    /**
     * Checkout items in cart or direct listing checkout.
     * POST /api/buyer/checkout
     */
    public function checkout(\App\Http\Requests\CheckoutRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $order = app(\App\Services\CheckoutService::class)->create($request->user(), $data);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['reservation'])) {
                return $this->errorResponse(
                    $exception->errors()['reservation'][0],
                    $exception->errors(),
                    409
                );
            }

            throw $exception;
        }

        return $this->successResponse($order, 'Khởi tạo đơn hàng thành công.', 201);
    }

    /**
     * Get buyer orders.
     * GET /api/buyer/orders
     */
    public function orders(Request $request): JsonResponse
    {
        $orders = $this->buyerService->getOrders($request->user()->user_id);
        $orders->each(fn ($order) => $order->setAttribute('return_policy', app(\App\Services\OrderReturnService::class)->policy($order)));

        return $this->successResponse($orders, 'Lấy lịch sử đơn hàng thành công.');
    }

    /**
     * Generate sandbox payment URL for an order.
     * POST /api/buyer/orders/{id}/pay
     */
    public function payOrder(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'provider' => 'nullable|string|in:SANDBOX,BANKING,MOMO,VNPAY,momo,vnpay,banking',
        ]);

        $provider = strtoupper($data['provider'] ?? 'MOMO');
        $result = $this->buyerService->payOrder($id, $request->user()->user_id, $provider);

        return $this->successResponse($result, 'Khởi tạo giao dịch thanh toán thành công.', 201);
    }

    /**
     * Submit C2B device trade-in request.
     * POST /api/buyer/trade-in
     */
    public function submitTradeIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'model_id' => 'required|integer|exists:product_models,model_id',
            'cosmetic_condition' => 'nullable|string|max:50',
            'screen_status' => 'nullable|string|max:50',
            'battery_status' => 'nullable|string|max:50',
            'accessories' => 'nullable|string|max:50',
            'storage_gb' => 'nullable|integer',
            'declared_condition' => 'nullable|string|max:50',
            'condition' => 'nullable|string|max:50',
            'preliminary_price' => 'nullable|numeric|min:0',
            'evidences' => 'nullable|array',
            'evidences.*.media_url' => 'required|string',
            'evidences.*.evidence_type' => 'nullable|string|max:30',
        ]);

        $tradeIn = $this->buyerService->createTradeInRequest($request->user()->user_id, $data);

        return $this->successResponse($tradeIn, 'Gửi yêu cầu thu mua máy cũ thành công.', 201);
    }

    /**
     * Respond to trade-in valuation.
     * POST /api/buyer/trade-in/{id}/respond
     */
    public function respondTradeIn(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => 'required|string|in:ACCEPT,REJECT,accept,reject',
            'valuation_id' => 'nullable|uuid',
        ]);

        $result = $this->buyerService->respondToTradeIn($request->user()->user_id, $id, strtoupper($data['decision']), null, [], $data['valuation_id'] ?? null);

        return $this->successResponse($result, 'Phản hồi báo giá thu mua thành công.');
    }
}
