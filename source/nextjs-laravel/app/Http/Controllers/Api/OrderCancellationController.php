<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Services\OrderCancellationService;
use Illuminate\Http\Request;

class OrderCancellationController extends Controller
{
    public function store(Request $request, string $id, OrderCancellationService $service)
    {
        $data = $request->validate(['reason' => 'required|in:'.implode(',', OrderCancellationService::REASONS), 'note' => 'required_if:reason,OTHER|nullable|string|min:5|max:1000', 'confirmed' => 'required|accepted']);
        $case = $service->request($request->user(), $id, $data);
        return $this->successResponse($case, $case->status === 'APPROVED' ? 'Đã hủy đơn hàng.' : 'Đã gửi yêu cầu hủy. Vui lòng chờ kết quả xử lý.');
    }
    public function review(Request $request, string $id, OrderCancellationService $service)
    {
        $data = $request->validate(['decision' => 'required|in:APPROVE,REJECT', 'note' => 'required|string|min:5|max:2000', 'carrier_confirmed' => 'sometimes|boolean', 'carrier_reference' => 'nullable|string|min:3|max:255']);
        return $this->successResponse($service->review($request->user(), $id, $data));
    }
    public function received(Request $request, string $id, OrderCancellationService $service)
    {
        $data = $request->validate(['receipt_reference' => 'required|string|min:3|max:255', 'note' => 'required|string|min:5|max:2000', 'confirmed' => 'required|accepted']);
        return $this->successResponse($service->received($request->user(), $id, $data));
    }
    public function refund(Request $request, string $id, OrderCancellationService $service)
    {
        $data = $request->validate(['refund_reference' => 'nullable|string|min:3|max:255|unique:order_cancellations,refund_reference', 'note' => 'required|string|min:5|max:2000', 'confirmed' => 'required|accepted']);
        return $this->successResponse($service->refund($request->user(), $id, $data));
    }
}
