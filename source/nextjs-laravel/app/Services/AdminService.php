<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\Order;
use App\Models\ProductModel;
use App\Models\TradeInRequest;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\TradeInRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class AdminService
{
    public function __construct(
        protected UserRepositoryInterface $userRepository,
        protected OrderRepositoryInterface $orderRepository,
        protected TradeInRepositoryInterface $tradeInRepository
    ) {}

    /**
     * Get system-wide operational statistics.
     */
    public function getSystemDashboard(): array
    {
        return [
            'total_users' => User::count(),
            'total_devices' => DeviceUnit::count(),
            'active_listings' => Listing::where('status', 'ACTIVE')->count(),
            'total_orders' => Order::count(),
            'pending_trade_in' => TradeInRequest::whereIn('status', ['SUBMITTED', 'RECEIVED'])->count(),
            'total_revenue' => Order::where('status', 'PAID')->sum('total_amount'),
        ];
    }

    /**
     * List all users with their roles.
     */
    public function getUsersList(): Collection
    {
        return $this->userRepository->getAllWithRoles();
    }

    /**
     * Assign a role to a specific user.
     */
    public function assignUserRole(string $userId, string $roleCode): void
    {
        $user = $this->userRepository->findById($userId);
        if ($user) {
            $this->userRepository->assignRole($user, $roleCode);
        }
    }

    /**
     * Create a new product model with category and brand.
     */
    public function createProductModel(array $data): ProductModel
    {
        return ProductModel::create($data);
    }

    /**
     * Get all platform orders.
     */
    public function getAllOrders(): Collection
    {
        return $this->orderRepository->getAllOrders();
    }

    /**
     * Get platform payouts.
     */
    public function getPayouts(?string $status = null): Collection
    {
        return $this->tradeInRepository->getPayouts($status);
    }

    /**
     * Record an admin-verified bank transfer and onboard the purchased device.
     */
    public function approvePayout(string $payoutId, string $adminId, array $deviceData = []): array
    {
        $result = $this->tradeInRepository->approvePayout($payoutId, $adminId, $deviceData);
        app(TradeInPayoutMailService::class)->send($payoutId,true);
        return $result;
    }

    /**
     * Publish an IN_STOCK device unit to the B2C marketplace.
     */
    public function publishListing(string $deviceUnitId, array $data = []): Listing
    {
        return $this->orderRepository->publishDeviceUnit($deviceUnitId, $data);
    }
}
