<?php

namespace Tests\Feature;

use App\Models\DeviceIdentifier;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PassportVersion;
use App\Models\ProductModel;
use App\Models\User;
use App\Services\BuyerService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class R05ConcurrencyAndOrderHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    public function test_concurrent_reservation_only_one_buyer_succeeds(): void
    {
        $listing = $this->createListing();
        $firstBuyer = $this->createBuyer('first@example.com');
        $secondBuyer = $this->createBuyer('second@example.com');
        $service = $this->app->make(BuyerService::class);

        $service->reserveDevice($firstBuyer->user_id, $listing->listing_id);
        $order = $service->checkout($firstBuyer->user_id, [$listing->listing_id]);

        $this->assertInstanceOf(Order::class, $order);
        $this->assertSame(1, Order::count());
        $this->assertSame('RESERVED', $listing->fresh()->status);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Thiết bị này đã được người khác giữ chỗ hoặc đặt mua');
        $service->reserveDevice($secondBuyer->user_id, $listing->listing_id);
    }

    public function test_order_snapshot_remains_unchanged_when_product_or_passport_updated(): void
    {
        $listing = $this->createListing();
        $buyer = $this->createBuyer('snapshot@example.com');
        $service = $this->app->make(BuyerService::class);

        $service->reserveDevice($buyer->user_id, $listing->listing_id);
        $order = $service->checkout($buyer->user_id, [$listing->listing_id]);
        $item = $order->items->first();
        $original = $item->only([
            'price_at_purchase',
            'unit_price',
            'product_name',
            'device_passport_code',
            'serial_number',
            'grade',
            'specs_snapshot',
        ]);

        $listing->update(['title' => 'Updated master title', 'price' => 999999]);
        $listing->passportVersion->update([
            'snapshot_data' => ['device_passport_code' => 'CHANGED', 'grade' => 'GRADE_C'],
        ]);
        $listing->deviceUnit->productModel->update(['model_name' => 'Updated model']);

        $this->assertSame($original, OrderItem::findOrFail($item->order_item_id)->only(array_keys($original)));
        $orderSnapshot = Order::findOrFail($order->order_id)->snapshot_data;
        $this->assertSame($original['unit_price'], (string) $orderSnapshot[0]['unit_price']);
        $this->assertSame($original['product_name'], $orderSnapshot[0]['product_name']);
        $this->assertSame($original['device_passport_code'], $orderSnapshot[0]['device_passport_code']);
    }

    public function test_expired_reservation_reverts_device_to_available(): void
    {
        $listing = $this->createListing();
        $buyer = $this->createBuyer('expired@example.com');
        $service = $this->app->make(BuyerService::class);

        $reservation = $service->reserveDevice($buyer->user_id, $listing->listing_id);
        $this->travel(11)->minutes();

        $service->getMarketplaceListings();

        $this->assertSame('EXPIRED', $reservation->fresh()->status);
        $this->assertSame('ACTIVE', $listing->fresh()->status);
    }

    private function createListing(): Listing
    {
        $model = ProductModel::query()->firstOrFail();
        $unit = DeviceUnit::create([
            'model_id' => $model->model_id,
            'ownership_status' => 'COMPANY',
            'physical_status' => 'AVAILABLE',
        ]);
        DeviceIdentifier::create([
            'device_unit_id' => $unit->device_unit_id,
            'serial_number' => 'SN-'.str_replace('-', '', $unit->device_unit_id),
            'imei' => 'IMEI-'.str_replace('-', '', $unit->device_unit_id),
        ]);
        $passport = DevicePassport::create([
            'device_unit_id' => $unit->device_unit_id,
            'current_version' => 1,
            'status' => 'VALID',
        ]);
        $version = PassportVersion::create([
            'passport_id' => $passport->passport_id,
            'version_number' => 1,
            'snapshot_data' => [
                'device_passport_code' => 'PASS-001',
                'grade' => 'GRADE_A',
                'specs' => ['storage_gb' => 128],
            ],
        ]);

        return Listing::create([
            'device_unit_id' => $unit->device_unit_id,
            'passport_version_id' => $version->version_id,
            'title' => 'iPhone 13',
            'price' => 12000000,
            'status' => 'ACTIVE',
        ]);
    }

    private function createBuyer(string $email): User
    {
        return User::create([
            'full_name' => 'R05 Buyer',
            'email' => $email,
            'password_hash' => bcrypt('password'),
            'phone' => '0900000000',
            'status' => 'ACTIVE',
        ]);
    }
}
