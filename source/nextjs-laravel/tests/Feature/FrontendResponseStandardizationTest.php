<?php

namespace Tests\Feature;

use App\Models\DeviceIdentifier;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\PassportVersion;
use App\Models\ProductModel;
use App\Services\LogisticsService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class FrontendResponseStandardizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    private function authenticate(string $email, string $password = '12345678'): string
    {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        $response = $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => $password,
        ]);

        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $response->json('data.access_token');
    }

    private function withAuth(string $token): static
    {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function createInStockDevice(?string $grade = 'GRADE_A_PLUS'): DeviceUnit
    {
        $model = ProductModel::firstOrFail();

        $unit = DeviceUnit::create([
            'model_id' => $model->model_id,
            'ownership_status' => 'COMPANY',
            'physical_status' => 'IN_STOCK',
        ]);

        DeviceIdentifier::create([
            'device_unit_id' => $unit->device_unit_id,
            'serial_number' => 'SN-B2C-'.strtoupper(Str::random(8)),
            'imei' => '358'.mt_rand(100000000000, 999999999999),
        ]);

        $passport = DevicePassport::create([
            'device_unit_id' => $unit->device_unit_id,
            'current_version' => 1,
            'status' => 'VERIFIED',
        ]);

        PassportVersion::create([
            'passport_id' => $passport->passport_id,
            'version_number' => 1,
            'snapshot_data' => [
                'device_passport_code' => 'PASS-B2C-001',
                'grade' => $grade,
                'grade_code' => $grade,
                'specs' => ['ram_gb' => 8, 'storage_gb' => 256],
            ],
        ]);

        return $unit;
    }

    /**
     * Test B2C Cart endpoint returns expires_at timer and Sticky Bottom Bar data for Next.js.
     */
    public function test_cart_response_includes_expires_at_timer_and_sticky_bottom_bar(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $adminToken = $this->authenticate('admin@reloop.vn');

        // 1. Create and publish a listing
        $device = $this->createInStockDevice('GRADE_A_PLUS');

        $publishRes = $this->withAuth($adminToken)
            ->postJson('/api/v1/admin/listings/publish', [
                'device_unit_id' => $device->device_unit_id,
                'title' => 'iPhone 15 Pro Max 256GB Like New',
                'price' => 24500000,
            ]);
        $listingId = $publishRes->json('data.listing_id');

        // 2. Add to cart & reserve listing (10-minute hold)
        $this->withAuth($buyerToken)
            ->postJson('/api/buyer/cart/add', ['listing_id' => $listingId])
            ->assertStatus(200);

        $this->withAuth($buyerToken)
            ->postJson("/api/buyer/listings/{$listingId}/reserve")
            ->assertStatus(201);

        // 3. Query Cart API
        $cartRes = $this->withAuth($buyerToken)
            ->getJson('/api/buyer/cart');

        $cartRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'sticky_bottom_bar' => [
                        'item_count' => 1,
                        'total_price' => 24500000,
                        'can_checkout' => true,
                        'has_active_reservation' => true,
                    ],
                ],
            ]);

        $data = $cartRes->json('data');
        $this->assertNotEmpty($data['expires_at']);
        $this->assertGreaterThan(0, $data['sticky_bottom_bar']['reservation_countdown_seconds']);
        $this->assertStringContainsString('24.500.000', $data['sticky_bottom_bar']['formatted_total_price']);
    }

    /**
     * Test Product Detail endpoint returns Device Passport Checklist (Pass / Replaced) & % Grade Badge.
     */
    public function test_product_detail_response_includes_passport_checklist_and_grade_badge(): void
    {
        $adminToken = $this->authenticate('admin@reloop.vn');
        $buyerToken = $this->authenticate('buyer@reloop.vn');

        $device = $this->createInStockDevice('GRADE_A_PLUS');

        $publishRes = $this->withAuth($adminToken)
            ->postJson('/api/v1/admin/listings/publish', [
                'device_unit_id' => $device->device_unit_id,
                'title' => 'iPhone 14 Pro 128GB Bản Quốc Tế',
                'price' => 18000000,
            ]);
        $listingId = $publishRes->json('data.listing_id');

        // Query Product Detail API
        $detailRes = $this->withAuth($buyerToken)
            ->getJson("/api/buyer/listings/{$listingId}");

        $detailRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'listing_id' => $listingId,
                    'grade_label_vn' => 'Như mới',
                    'device_passport_tab' => [
                        'grade_badge' => [
                            'badge_text' => 'Như mới',
                        ],
                    ],
                ],
            ]);

        $checklist = $detailRes->json('data.device_passport_tab.checklist');
        $this->assertIsArray($checklist);
        $this->assertNotEmpty($checklist);

        foreach ($checklist as $item) {
            $this->assertArrayHasKey('component_name', $item);
            $this->assertArrayHasKey('status', $item);
            $this->assertContains($item['status'], ['PASS', 'REPLACED', 'FAILED', 'UNKNOWN']);
            $this->assertArrayHasKey('is_original', $item);
            $this->assertArrayHasKey('note', $item);
        }
    }

    /**
     * Test Trade-in detail endpoint returns tracking_timeline array for Shopee-style vertical timeline.
     */
    public function test_trade_in_detail_includes_tracking_timeline_array(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $model = ProductModel::firstOrFail();

        // 1. Submit trade-in request
        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'delivery_method' => LogisticsService::DELIVERY_DOOR_TO_DOOR,
                'pickup_address' => '456 Hai Bà Trưng, Quận 3, TP.HCM',
            ]);
        $requestId = $submitRes->json('data.request_id');

        // 2. Staff confirms logistics handoff
        $this->withAuth($this->authenticate('inspector@reloop.vn'))
            ->postJson("/api/v1/trade-in/{$requestId}/logistics-status", [
                'status' => LogisticsService::STATUS_IN_TRANSIT,
                'note' => 'Shipper đang chuyển máy về kho',
            ]);

        // 3. Query Trade-in Detail
        $detailRes = $this->withAuth($buyerToken)
            ->getJson("/api/v1/trade-in/{$requestId}");

        $detailRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'request_id' => $requestId,
                ],
            ]);

        $timeline = $detailRes->json('data.tracking_timeline');
        $this->assertIsArray($timeline);
        $this->assertCount(2, $timeline);
        $this->assertSame('PICKUP_SCHEDULED', $timeline[0]['status']);
        $this->assertSame('IN_TRANSIT', $timeline[1]['status']);
        $this->assertNotEmpty($timeline[0]['event_time']);
        $this->assertNotEmpty($timeline[0]['title']);
    }
}
