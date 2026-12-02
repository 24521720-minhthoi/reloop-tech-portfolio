<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TradeInQuestionnaireRequest;
use App\Models\ReverseShipment;
use App\Models\TradeInRequest;
use App\Services\BuyerService;
use App\Services\LogisticsService;
use App\Services\ValuationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TradeInRequestController extends Controller
{
    public function __construct(
        protected BuyerService $buyerService,
        protected ValuationService $valuationService,
        protected LogisticsService $logisticsService
    ) {}

    /**
     * Instant preliminary estimate based on 3-step KEH questionnaire without database persistence.
     * POST /api/v1/trade-in/estimate
     */
    public function estimate(TradeInQuestionnaireRequest $request): JsonResponse
    {
        $valuation = $this->valuationService->calculateInstantValuation(
            (int) $request->input('model_id'),
            $request->validated()
        );

        return $this->successResponse([
            'preliminary_price' => $valuation['preliminary_price'],
            'summary_selections' => $valuation['summary_selections'],
            'quote_expires_at' => $valuation['quote_expires_at'],
            'explanation' => $valuation['explanation'],
        ], 'Tính giá sơ bộ tức thì thành công.');
    }

    /**
     * Submit C2B device trade-in request with 3-step questionnaire and instant preliminary valuation.
     * POST /api/v1/trade-in/submit
     */
    public function submit(TradeInQuestionnaireRequest $request): JsonResponse
    {
        $tradeIn = $this->buyerService->createTradeInRequest(
            $request->user()->user_id,
            $request->validated()
        );

        return $this->successResponse($tradeIn, 'Gửi yêu cầu thu mua máy cũ thành công.', 201);
    }

    /**
     * Customer responds to final valuation (ACCEPT / REJECT) within 48 hours.
     * When REJECTed, Shopee Reverse Logistics is automatically initiated.
     * POST /api/v1/trade-in/{id}/respond
     */
    public function respond(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'decision' => 'required|string|in:ACCEPT,REJECT,accept,reject',
            'valuation_id' => 'nullable|uuid',
            'rejection_reason' => 'nullable|string|max:255',
            'return_address' => 'nullable|string|max:500',
            'return_contact_name' => 'nullable|string|max:100',
            'return_contact_phone' => 'nullable|string|max:30',
        ]);

        $result = $this->buyerService->respondToTradeIn(
            $request->user()->user_id, $id, strtoupper($data['decision']), $data['rejection_reason'] ?? null,
            array_intersect_key($data, array_flip(['return_address', 'return_contact_name', 'return_contact_phone'])),
            $data['valuation_id'] ?? null
        );

        return $this->successResponse($result, 'Phản hồi báo giá thu mua thành công.');
    }

    /**
     * Get real-time tracking timeline for a trade-in shipment.
     * GET /api/v1/trade-in/{id}/tracking
     */
    public function tracking(Request $request, string $id): JsonResponse
    {
        $tradeIn = TradeInRequest::where('request_id', $id)->orWhere('tracking_code', $id)->first()
            ?? ReverseShipment::where('tracking_code', $id)->first()?->tradeInRequest;
        $user = $request->user();
        abort_unless($tradeIn && $user && ($tradeIn->user_id === $user->user_id || $user->roles()->whereIn('role_code', ['ADMIN', 'INSPECTOR'])->exists()), 404);
        $timeline = $this->logisticsService->getTrackingTimeline($id);

        return $this->successResponse($timeline, 'Lấy thông tin lộ trình vận đơn thành công.');
    }

    /**
     * Get details of a trade-in request.
     * GET /api/v1/trade-in/{id}
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $tradeIn = $this->buyerService->getTradeInDetail($request->user()->user_id, $id);
        $tradeIn->load('reverseShipment');
        $quotes = app(\App\Services\TradeInQuoteService::class);
        $history = $quotes->history($tradeIn);
        $tradeIn->setAttribute('final_offer', $history->first() ? $quotes->present($history->first()) : null);
        $tradeIn->setAttribute('quote_history', $history->map(fn ($quote) => $quotes->present($quote))->values());

        return $this->successResponse($tradeIn, 'Lấy thông tin yêu cầu thu mua thành công.');
    }

    public function index(Request $request): JsonResponse
    {
        $requests = TradeInRequest::with(['productModel', 'trackings', 'reverseShipment'])
            ->where('user_id', $request->user()->user_id)->latest()->get();

        return $this->successResponse($requests);
    }
}
