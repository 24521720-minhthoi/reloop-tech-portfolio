<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GradingPolicy;
use App\Services\DeviceLifecycleService;
use App\Services\InspectorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InspectorController extends Controller
{
    public function __construct(
        protected InspectorService $inspectorService,
        protected DeviceLifecycleService $deviceLifecycleService
    ) {}

    public function startSecondLife(Request $request, string $deviceUnitId): JsonResponse
    {
        $data = $request->validate([
            'snapshot_data' => 'nullable|array',
        ]);

        return $this->successResponse(
            $this->deviceLifecycleService->startSecondLife($deviceUnitId, $data['snapshot_data'] ?? []),
            'Đã khởi tạo vòng đời thứ hai và ẩn danh lịch sử chủ sở hữu.',
            201
        );
    }

    /**
     * Get pending trade-in inspection queue.
     * GET /api/inspector/queue
     */
    public function queue(): JsonResponse
    {
        $queue = $this->inspectorService->getPendingQueue();

        return $this->successResponse($queue, 'Lấy danh sách hàng chờ kiểm định thành công.');
    }

    /**
     * Start an inspection.
     * POST /api/inspector/inspections/start
     */
    public function startInspection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'request_id' => 'required|uuid|exists:trade_in_requests,request_id',
        ]);

        $inspection = $this->inspectorService->startInspection($data['request_id'], $request->user()->user_id);

        return $this->successResponse($inspection, 'Bắt đầu quy trình kiểm định thành công.', 201);
    }

    /**
     * Submit diagnostic test results.
     * POST /api/inspector/inspections/{inspectionId}/tests
     */
    public function submitTests(Request $request, string $inspectionId): JsonResponse
    {
        $data = $request->validate([
            'results' => 'required|array|min:1',
            'results.*.component_name' => 'required|string|max:100',
            'results.*.pass_status' => 'required|boolean',
            'results.*.note' => 'nullable|string',
        ]);

        $this->inspectorService->submitTestResults($inspectionId, $data['results']);

        return $this->successResponse(null, 'Lưu kết quả kiểm tra linh kiện thành công.');
    }

    /**
     * Record grade assessment.
     * POST /api/inspector/inspections/{inspectionId}/grade
     */
    public function assessGrade(Request $request, string $inspectionId): JsonResponse
    {
        $data = $request->validate([
            'policy_id' => 'required|integer|exists:grading_policies,policy_id',
            'grade_code' => 'required|string|max:20',
        ]);

        $this->inspectorService->assessGrade($inspectionId, $data['policy_id'], $data['grade_code']);

        return $this->successResponse(null, 'Phân loại cấp độ máy thành công.');
    }

    /**
     * Issue valuation offer.
     * POST /api/inspector/inspections/{inspectionId}/valuation
     */
    public function issueValuation(Request $request, string $inspectionId): JsonResponse
    {
        $data = $request->validate([
            'final_price' => 'required|numeric|min:0',
            'valid_hours' => 'nullable|integer|min:1|max:168',
        ]);

        $valuation = $this->inspectorService->issueValuation(
            $inspectionId,
            (float) $data['final_price'],
            $data['valid_hours'] ?? 48,
            $request->user()->user_id
        );

        return $this->successResponse($valuation, 'Định giá máy thành công (Hiệu lực: 48 giờ).', 201);
    }

    /**
     * Create or update digital passport snapshot.
     * POST /api/inspector/device-passports/snapshot
     */
    public function createPassportSnapshot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_unit_id' => 'required|uuid|exists:device_units,device_unit_id',
            'snapshot_data' => 'required|array',
        ]);

        $version = $this->inspectorService->createPassportSnapshot($data['device_unit_id'], $data['snapshot_data']);

        return $this->successResponse($version, 'Sinh phiên bản Device Passport thành công.', 201);
    }

    /**
     * Get grading policies.
     * GET /api/inspector/grading-policies
     */
    public function gradingPolicies(): JsonResponse
    {
        $policies = GradingPolicy::all();

        return $this->successResponse($policies, 'Lấy tiêu chuẩn phân hạng thành công.');
    }
}
