<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    public function __construct(
        protected AdminService $adminService
    ) {}

    /**
     * Get admin operational overview.
     * GET /api/admin/dashboard
     */
    public function dashboard(): JsonResponse
    {
        $metrics = $this->adminService->getSystemDashboard();

        return $this->successResponse($metrics, 'Lấy dữ liệu tổng quan quản trị thành công.');
    }

    /**
     * Get all users.
     * GET /api/admin/users
     */
    public function users(): JsonResponse
    {
        $users = $this->adminService->getUsersList();

        return $this->successResponse($users, 'Lấy danh sách người dùng thành công.');
    }

    /**
     * Assign role to user.
     * POST /api/admin/users/assign-role
     */
    public function assignRole(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => 'required|uuid|exists:users,user_id',
            'role_code' => 'required|string|exists:roles,role_code',
        ]);

        $this->adminService->assignUserRole($data['user_id'], $data['role_code']);

        return $this->successResponse(null, 'Gán vai trò cho người dùng thành công.');
    }

    /**
     * Create product model.
     * POST /api/admin/product-models
     */
    public function createProductModel(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => 'required|integer|exists:categories,category_id',
            'brand_id' => 'required|integer|exists:brands,brand_id',
            'model_name' => 'required|string|max:255',
        ]);

        $model = $this->adminService->createProductModel($data);

        return $this->successResponse($model, 'Tạo model sản phẩm thành công.', 201);
    }

    /**
     * Get all platform orders.
     * GET /api/admin/orders
     */
    public function orders(): JsonResponse
    {
        $orders = $this->adminService->getAllOrders();

        return $this->successResponse($orders, 'Lấy danh sách đơn hàng toàn sàn thành công.');
    }

    /**
     * Get system roles.
     * GET /api/admin/roles
     */
    public function roles(): JsonResponse
    {
        $roles = Role::all();

        return $this->successResponse($roles, 'Lấy danh sách vai trò hệ thống thành công.');
    }

    /**
     * Get list of payouts.
     * GET /api/admin/payouts
     */
    public function payouts(Request $request): JsonResponse
    {
        $payouts = $this->adminService->getPayouts($request->query('status'));

        return $this->successResponse($payouts, 'Lấy danh sách giải ngân thu mua thành công.');
    }

    /**
     * Approve trade-in payout and onboard device to inventory.
     * POST /api/admin/payouts/{payoutId}/approve
     */
    public function approvePayout(Request $request, string $payoutId): JsonResponse
    {
        return $this->reconcilePayout($request,$payoutId);
    }

    public function reconcilePayout(Request $request, string $payoutId): JsonResponse
    {
        $data = $request->validate([
            'payment_reference' => 'required|string|min:3|max:255',
            'serial_number' => 'required|string|max:100',
            'imei' => 'nullable|string|max:100',
            'preparation_token'=>'required|uuid','amount'=>'required|integer|min:1',
            'recipient_confirmed'=>'required|accepted','transfer_confirmed'=>'required|accepted',
        ]);
        $result = $this->adminService->approvePayout($payoutId, $request->user()->user_id, $data);
        return $this->successResponse($result, 'Đã ghi nhận giao dịch chi trả được đối soát và nhập kho thiết bị.');
    }

    /**
     * Publish an IN_STOCK device unit to the B2C marketplace.
     * POST /api/admin/listings/publish
     * POST /api/admin/listings/{deviceUnitId}/publish
     */
    public function publishListing(Request $request, ?string $deviceUnitId = null): JsonResponse
    {
        $targetId = $deviceUnitId ?? $request->input('device_unit_id');

        if (! $targetId) {
            return $this->errorResponse(
                'Vui lòng cung cấp mã thiết bị (device_unit_id).',
                ['device_unit_id' => ['Mã thiết bị là bắt buộc.']],
                422
            );
        }

        $data = $request->validate([
            'device_unit_id' => 'nullable|uuid|exists:device_units,device_unit_id',
            'title' => 'nullable|string|max:255',
            'price' => 'nullable|numeric|min:0',
            'image_url' => ['nullable', 'string', 'max:1000', 'regex:~^(https?://[^\s]+|/storage/product-photos/[a-zA-Z0-9._-]+)$~'],
            'description' => 'nullable|string|max:10000',
        ]);

        $listing = $this->adminService->publishListing($targetId, $data);

        return $this->successResponse($listing, 'Duyệt đăng bán máy lên sàn B2C thành công.', 201);
    }
}
