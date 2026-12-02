<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\{InspectionChatService, TradeInQuoteService};
use Illuminate\Http\Request;

class TradeInQuoteController extends Controller
{
    public function show(Request $request, string $id, InspectionChatService $chat, TradeInQuoteService $quotes)
    {
        return $this->successResponse($quotes->room($chat->accessible($request->user(), $id), $request->user()));
    }

    public function revise(Request $request, string $id, TradeInQuoteService $quotes)
    {
        $data = $request->validate(['expected_valuation_id' => 'required|uuid', 'final_price' => 'required|integer|min:1|max:999999999999',
            'reason' => 'required|string|min:10|max:2000', 'valid_hours' => 'sometimes|integer|min:1|max:168', 'confirmed' => 'required|accepted']);
        $quote = $quotes->revise($request->user(), $id, $data);
        return $this->successResponse($quotes->present($quote), 'Đã phát hành báo giá mới. Chờ khách xác nhận lại.', 201);
    }
}
