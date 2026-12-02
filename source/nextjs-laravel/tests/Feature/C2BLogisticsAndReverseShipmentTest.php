<?php

namespace Tests\Feature;

use App\Models\CustodyRecord;
use App\Models\GradingPolicy;
use App\Models\ProductModel;
use App\Models\QuoteDecision;
use App\Models\ReverseShipment;
use App\Models\TradeInTracking;
use App\Services\LogisticsService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class C2BLogisticsAndReverseShipmentTest extends TestCase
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

    /**
     * Test full lifecycle:
     * Customer Door-to-door pickup -> In Transit -> Warehouse Received ->
     * In Inspection -> Final Quote -> Customer REJECT -> Automatic Shopee Reverse Logistics.
     */
    public function test_full_lifecycle_pickup_to_reject_reverse_logistics(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $inspectorToken = $this->authenticate('inspector@reloop.vn');
        $model = ProductModel::firstOrFail();
        $policy = GradingPolicy::firstOrFail();

        // 1. Khách hàng gửi yêu cầu thu mua chọn Door-to-door pickup
        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'cosmetic_condition' => 'LIKE_NEW_99',
                'screen_status' => 'ORIGINAL_INTACT',
                'battery_status' => 'HEALTH_ABOVE_85',
                'accessories' => 'FULL_BOX',
                'storage_gb' => 256,
                'delivery_method' => LogisticsService::DELIVERY_DOOR_TO_DOOR,
                'pickup_address' => 'Số 123 Đường Lê Lợi, Phường Bến Nghé, Quận 1, TP.HCM',
                'pickup_contact_name' => 'Nguyễn Văn Khách Hàng',
                'pickup_contact_phone' => '0909123456',
            ]);

        $submitRes->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'status' => 'SUBMITTED',
                    'delivery_method' => 'DOOR_TO_DOOR_PICKUP',
                    'logistics_status' => 'PICKUP_SCHEDULED',
                    'pickup_contact_name' => 'Nguyễn Văn Khách Hàng',
                ],
            ]);

        $requestId = $submitRes->json('data.request_id');
        $trackingCode = $submitRes->json('data.tracking_code');

        $this->assertNotEmpty($trackingCode);
        $this->assertStringStartsWith('RLT-SP-', $trackingCode);

        // Kiểm tra Database có CustodyRecord ban đầu và TradeInTracking
        $this->assertDatabaseHas('custody_records', [
            'request_id' => $requestId,
            'status' => 'IN_CUSTODY',
        ]);
        $this->assertDatabaseHas('trade_in_trackings', [
            'request_id' => $requestId,
            'status' => 'PICKUP_SCHEDULED',
        ]);

        // 2. Shipper cập nhật lộ trình: IN_TRANSIT -> WAREHOUSE_RECEIVED
        $transitRes = $this->withAuth($inspectorToken)
            ->postJson("/api/v1/trade-in/{$requestId}/logistics-status", [
                'status' => LogisticsService::STATUS_IN_TRANSIT,
                'note' => 'Shipper đã lấy máy thành công, đang trên đường về kho thẩm định',
                'location' => 'Bưu cục Quận 1 Hub',
            ]);
        $transitRes->assertStatus(200);

        $warehouseRes = $this->withAuth($inspectorToken)
            ->postJson("/api/v1/trade-in/{$requestId}/logistics-status", [
                'status' => LogisticsService::STATUS_WAREHOUSE_RECEIVED,
                'note' => 'Kiện hàng đã nhập kho ReLoop Hub an toàn, niêm phong nguyên vẹn',
                'location' => 'Tổng kho ReLoop TP.HCM',
            ]);
        $warehouseRes->assertStatus(200);

        // 3. Kỹ thuật viên bắt đầu kiểm định -> IN_INSPECTION
        $startInspectRes = $this->withAuth($inspectorToken)
            ->postJson('/api/inspector/inspections/start', [
                'request_id' => $requestId,
            ]);
        $startInspectRes->assertStatus(201);
        $inspectionId = $startInspectRes->json('data.inspection_id');

        // Thẩm định & Định giá cuối cùng -> FINAL_QUOTE_PENDING
        $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/grade", [
                'policy_id' => $policy->policy_id,
                'grade_code' => $policy->grade_code,
            ])->assertStatus(200);

        $valRes = $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/valuation", [
                'final_price' => 8500000,
                'valid_hours' => 48,
            ]);
        $valRes->assertStatus(201);
        $valuationId = $valRes->json('data.valuation_id');

        // Kiểm tra lộ trình hiện tại qua Endpoint tracking
        $trackingRes = $this->withAuth($buyerToken)
            ->getJson("/api/v1/trade-in/{$requestId}/tracking");

        $trackingRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'tracking_code' => $trackingCode,
                    'current_status' => 'FINAL_QUOTE_PENDING',
                ],
            ]);

        $timeline = collect($trackingRes->json('data.timeline'));
        $statuses = $timeline->pluck('status')->all();
        $this->assertContains('PICKUP_SCHEDULED', $statuses);
        $this->assertContains('IN_TRANSIT', $statuses);
        $this->assertContains('WAREHOUSE_RECEIVED', $statuses);
        $this->assertContains('IN_INSPECTION', $statuses);
        $this->assertContains('FINAL_QUOTE_PENDING', $statuses);

        // 4. Khách hàng REJECT Báo giá cuối cùng -> Kích hoạt Shopee Reverse Logistics
        $rejectionReason = 'Mức định giá 8.5 triệu thấp hơn giá kỳ vọng 10 triệu của tôi.';
        $respondRes = $this->withAuth($buyerToken)
            ->postJson("/api/v1/trade-in/{$requestId}/respond", [
                'decision' => 'REJECT',
                'rejection_reason' => $rejectionReason,
            ]);

        $respondRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'decision' => 'REJECT',
                    'trade_in_request' => [
                        'status' => 'REJECTED',
                        'logistics_status' => 'RETURN_PENDING',
                    ],
                ],
            ]);

        $reverseShipmentData = $respondRes->json('data.reverse_shipment');
        $this->assertNotNull($reverseShipmentData);
        $this->assertStringStartsWith('RLT-REV-', $reverseShipmentData['tracking_code']);
        $this->assertSame('RETURN_PENDING', $reverseShipmentData['status']);
        $this->assertSame('Số 123 Đường Lê Lợi, Phường Bến Nghé, Quận 1, TP.HCM', $reverseShipmentData['return_address']);
        $this->assertSame('Nguyễn Văn Khách Hàng', $reverseShipmentData['recipient_name']);
        $this->assertSame('0909123456', $reverseShipmentData['recipient_phone']);
        $this->assertSame($rejectionReason, $reverseShipmentData['rejection_reason']);

        // 5. Kiểm tra tính toàn vẹn và đối soát trong Database
        // CustodyRecord chuyển trạng thái RETURN_PENDING
        $this->assertDatabaseHas('custody_records', [
            'request_id' => $requestId,
            'status' => 'RETURN_PENDING',
        ]);

        // QuoteDecision ghi nhận lý do từ chối và ghi vết đối soát minh bạch
        $this->assertDatabaseHas('quote_decisions', [
            'valuation_id' => $valuationId,
            'user_decision' => 'REJECT',
            'rejection_reason' => $rejectionReason,
        ]);
        $decision = QuoteDecision::where('valuation_id', $valuationId)->firstOrFail();
        $this->assertStringContainsString('Shopee Reverse Logistics', $decision->audit_note);

        // ReverseShipment tồn tại trong DB
        $this->assertDatabaseHas('reverse_shipments', [
            'request_id' => $requestId,
            'valuation_id' => $valuationId,
            'tracking_code' => $reverseShipmentData['tracking_code'],
            'status' => 'RETURN_PENDING',
        ]);

        // TradeInTracking đã ghi nhận mốc RETURN_PENDING
        $this->assertDatabaseHas('trade_in_trackings', [
            'request_id' => $requestId,
            'status' => 'RETURN_PENDING',
        ]);

        // 6. Tra cứu lại Timeline sau khi hoàn hàng
        $trackingAfterReject = $this->getJson("/api/v1/logistics/tracking/{$trackingCode}");
        $trackingAfterReject->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'current_status' => 'RETURN_PENDING',
                    'reverse_shipment' => [
                        'tracking_code' => $reverseShipmentData['tracking_code'],
                        'status' => 'RETURN_PENDING',
                        'rejection_reason' => $rejectionReason,
                    ],
                ],
            ]);
    }

    /**
     * Test Drop-off pickup method option.
     */
    public function test_customer_selects_drop_off_method(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $model = ProductModel::firstOrFail();

        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'delivery_method' => LogisticsService::DELIVERY_DROP_OFF,
            ]);

        $submitRes->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'delivery_method' => 'DROP_OFF',
                    'logistics_status' => 'PICKUP_SCHEDULED',
                ],
            ]);

        $requestId = $submitRes->json('data.request_id');
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'delivery_method' => 'DROP_OFF',
        ]);
    }
}
