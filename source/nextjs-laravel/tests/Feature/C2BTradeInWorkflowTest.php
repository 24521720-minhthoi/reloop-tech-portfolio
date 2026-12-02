<?php

namespace Tests\Feature;

use App\Models\Acquisition;
use App\Models\CustodyRecord;
use App\Models\DeviceIdentifier;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\GradingPolicy;
use App\Models\LifecycleCycle;
use App\Models\PassportVersion;
use App\Models\Payout;
use App\Models\ProductModel;
use App\Models\TradeInRequest;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class C2BTradeInWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    /**
     * Helper to authenticate user by email without bleeding session/guards across requests.
     */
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

    /**
     * Helper to execute request with clean guard cache.
     */
    private function withAuth(string $token): static
    {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    public function test_customer_submits_trade_in_with_automatic_preliminary_valuation(): void
    {
        $token = $this->authenticate('buyer@reloop.vn');
        $model = ProductModel::firstOrFail();

        $response = $this->withAuth($token)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'declared_condition' => 'LIKE_NEW',
                'storage_gb' => 256,
                'evidences' => [
                    [
                        'media_url' => 'https://cdn.reloop.vn/evidence1.jpg',
                        'evidence_type' => 'PHOTO',
                    ],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Gửi yêu cầu thu mua máy cũ thành công.',
                'data' => [
                    'status' => 'SUBMITTED',
                ],
            ]);

        $this->assertGreaterThan(0, (float) $response->json('data.preliminary_price'));

        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $response->json('data.request_id'),
            'status' => 'SUBMITTED',
        ]);

        $this->assertDatabaseHas('evidences', [
            'request_id' => $response->json('data.request_id'),
            'media_url' => 'https://cdn.reloop.vn/evidence1.jpg',
        ]);
    }

    public function test_inspector_examines_and_issues_final_valuation(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $inspectorToken = $this->authenticate('inspector@reloop.vn');
        $model = ProductModel::firstOrFail();
        $policy = GradingPolicy::firstOrFail();

        // 1. Buyer submits request
        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'declared_condition' => 'GOOD',
            ]);
        $requestId = $submitRes->json('data.request_id');

        // 2. Inspector views queue
        $queueRes = $this->withAuth($inspectorToken)
            ->getJson('/api/inspector/queue');
        $queueRes->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        // 3. Inspector starts inspection
        $startRes = $this->withAuth($inspectorToken)
            ->postJson('/api/inspector/inspections/start', [
                'request_id' => $requestId,
            ]);
        $startRes->assertStatus(201);
        $inspectionId = $startRes->json('data.inspection_id');

        $this->assertDatabaseHas('inspections', [
            'inspection_id' => $inspectionId,
            'status' => 'IN_PROGRESS',
        ]);
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'status' => 'INSPECTING',
        ]);

        // 4. Inspector submits diagnostic checklist
        $testsRes = $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/tests", [
                'results' => [
                    ['component_name' => 'Màn hình cảm ứng', 'pass_status' => true, 'note' => 'Không trầy'],
                    ['component_name' => 'Dung lượng pin', 'pass_status' => true, 'note' => 'Pin 94%'],
                    ['component_name' => 'Cụm camera', 'pass_status' => true, 'note' => 'Chụp sắc nét'],
                ],
            ]);
        $testsRes->assertStatus(200);

        $this->assertDatabaseHas('test_results', [
            'inspection_id' => $inspectionId,
            'component_name' => 'Màn hình cảm ứng',
            'pass_status' => true,
        ]);

        // 5. Inspector assesses Grade
        $gradeRes = $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/grade", [
                'policy_id' => $policy->policy_id,
                'grade_code' => 'GRADE_A',
            ]);
        $gradeRes->assertStatus(200);

        $this->assertDatabaseHas('grade_assessments', [
            'inspection_id' => $inspectionId,
            'grade_code' => 'GRADE_A',
        ]);

        // 6. Inspector issues Final Valuation (valid for 48h)
        $valuationRes = $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/valuation", [
                'final_price' => 10500000,
                'valid_hours' => 48,
            ]);
        $valuationRes->assertStatus(201);
        $valuationId = $valuationRes->json('data.valuation_id');

        $this->assertDatabaseHas('valuations', [
            'valuation_id' => $valuationId,
            'final_price' => 10500000,
            'status' => 'PENDING',
        ]);
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'status' => 'VALUATED',
        ]);
    }

    public function test_customer_cannot_respond_after_48_hours_expiration(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $inspectorToken = $this->authenticate('inspector@reloop.vn');
        $model = ProductModel::firstOrFail();

        // 1. Submit trade-in
        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', ['model_id' => $model->model_id]);
        $requestId = $submitRes->json('data.request_id');

        // 2. Start inspection & issue valuation
        $startRes = $this->withAuth($inspectorToken)
            ->postJson('/api/inspector/inspections/start', ['request_id' => $requestId]);
        $inspectionId = $startRes->json('data.inspection_id');

        $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/valuation", [
                'final_price' => 9000000,
                'valid_hours' => 48,
            ]);

        // 3. Travel past 48 hours
        $this->travel(49)->hours();

        // 4. Customer tries to accept expired valuation
        $respondRes = $this->withAuth($buyerToken)
            ->postJson("/api/v1/trade-in/{$requestId}/respond", [
                'decision' => 'ACCEPT',
            ]);

        $respondRes->assertStatus(422)
            ->assertJsonValidationErrors(['valuation']);

        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'status' => 'EXPIRED',
        ]);
    }

    public function test_customer_accepts_valuation_and_admin_approves_payout_into_inventory(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $inspectorToken = $this->authenticate('inspector@reloop.vn');
        $adminToken = $this->authenticate('admin@reloop.vn');
        $model = ProductModel::firstOrFail();
        $policy = GradingPolicy::firstOrFail();

        // Step 1: Customer submits trade-in request
        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'declared_condition' => 'GRADE_A',
            ]);
        $requestId = $submitRes->json('data.request_id');

        // Step 2: Inspector processes checklist, grades and issues final valuation
        $startRes = $this->withAuth($inspectorToken)
            ->postJson('/api/inspector/inspections/start', ['request_id' => $requestId]);
        $inspectionId = $startRes->json('data.inspection_id');

        $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/tests", [
                'results' => [
                    ['component_name' => 'Màn hình', 'pass_status' => true],
                    ['component_name' => 'Pin', 'pass_status' => true],
                ],
            ]);

        $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/grade", [
                'policy_id' => $policy->policy_id,
                'grade_code' => 'GRADE_A',
            ]);

        $valRes = $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/valuation", [
                'final_price' => 11500000,
                'valid_hours' => 48,
            ]);
        $valuationId = $valRes->json('data.valuation_id');

        // Step 3: Customer accepts final valuation within 48h
        $respondRes = $this->withAuth($buyerToken)
            ->postJson("/api/v1/trade-in/{$requestId}/respond", [
                'decision' => 'ACCEPT',
            ]);

        $respondRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Phản hồi báo giá thu mua thành công.',
                'data' => [
                    'decision' => 'ACCEPT',
                ],
            ]);

        $this->assertDatabaseHas('quote_decisions', [
            'valuation_id' => $valuationId,
            'user_decision' => 'ACCEPT',
        ]);
        $this->assertDatabaseHas('valuations', [
            'valuation_id' => $valuationId,
            'status' => 'ACCEPTED',
        ]);
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'status' => 'ACCEPTED',
        ]);

        $acquisition = Acquisition::where('valuation_id', $valuationId)->firstOrFail();
        $this->assertSame('ACQUIRED', $acquisition->status);

        $payout = Payout::where('acquisition_id', $acquisition->acquisition_id)->firstOrFail();
        $this->assertSame('PENDING', $payout->status);
        $this->assertEquals(11500000, (float) $payout->amount);

        // Step 4: Admin views payouts
        $payoutsListRes = $this->withAuth($adminToken)
            ->getJson('/api/admin/payouts?status=PENDING');
        $payoutsListRes->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);

        // Step 5: Admin approves Payout -> PAID_OUT -> onboards DeviceUnit into inventory (IN_STOCK)
        $this->withAuth($buyerToken)->putJson("/api/buyer/trade-in/{$requestId}/payout-details",[
            'expected_version'=>0,'bank_bin'=>'970436','account_number'=>'1234567890','account_name'=>'SELLER TEST','confirmed'=>true,
        ])->assertOk();
        $prepared=$this->withAuth($adminToken)->postJson("/api/admin/payouts/{$payout->payout_id}/prepare",[
            'details_version'=>1,'amount'=>11500000,'confirmed'=>true,
        ])->assertOk()->json('data');
        $approveRes = $this->withAuth($adminToken)
            ->postJson("/api/admin/payouts/{$payout->payout_id}/approve", [
                'serial_number' => 'SN-C2B-998877',
                'imei' => '359123456789012',
                'amount'=>11500000,'preparation_token'=>$prepared['preparation_token'],'payment_reference'=>'C2B-BANK-TEST-001','recipient_confirmed'=>true,'transfer_confirmed'=>true,
            ]);

        $approveRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Đã ghi nhận giao dịch chi trả được đối soát và nhập kho thiết bị.',
                'data' => [
                    'payout' => [
                        'status' => 'PAID_OUT',
                    ],
                    'device_unit' => [
                        'ownership_status' => 'COMPANY',
                        'physical_status' => 'IN_STOCK',
                    ],
                ],
            ]);

        // Verify status updates
        $this->assertSame('PAID_OUT', $payout->fresh()->status);
        $this->assertSame('COMPLETED', $acquisition->fresh()->status);
        $this->assertSame('PAID_OUT', TradeInRequest::findOrFail($requestId)->status);

        // Verify DeviceUnit created in stock
        $deviceUnit = DeviceUnit::where('model_id', $model->model_id)
            ->where('ownership_status', 'COMPANY')
            ->where('physical_status', 'IN_STOCK')
            ->firstOrFail();

        // Verify DeviceIdentifier
        $identifier = DeviceIdentifier::where('device_unit_id', $deviceUnit->device_unit_id)->firstOrFail();
        $this->assertSame('SN-C2B-998877', $identifier->serial_number);
        $this->assertSame('359123456789012', $identifier->imei);

        // Verify LifecycleCycle
        $cycle = LifecycleCycle::where('device_unit_id', $deviceUnit->device_unit_id)->firstOrFail();
        $this->assertSame(1, $cycle->cycle_number);
        $this->assertSame('IN_STOCK', $cycle->current_stage);

        // Verify CustodyRecord
        $custody = CustodyRecord::where('device_unit_id', $deviceUnit->device_unit_id)->firstOrFail();
        $this->assertSame('WAREHOUSE', $custody->holder_type);

        // Verify DevicePassport and PassportVersion
        $passport = DevicePassport::where('device_unit_id', $deviceUnit->device_unit_id)->firstOrFail();
        $this->assertSame(1, $passport->current_version);
        $this->assertSame('VERIFIED', $passport->status);

        $version = PassportVersion::where('passport_id', $passport->passport_id)->firstOrFail();
        $this->assertSame(1, $version->version_number);
        $this->assertSame('GRADE_A', $version->snapshot_data['grade']);
        $this->assertSame('SN-C2B-998877', $version->snapshot_data['serial_number']);
        $this->assertSame($requestId, $version->snapshot_data['trade_in_request_id']);
    }

    public function test_customer_rejects_valuation_closes_trade_in_without_payout(): void
    {
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $inspectorToken = $this->authenticate('inspector@reloop.vn');
        $model = ProductModel::firstOrFail();

        // 1. Submit trade-in
        $submitRes = $this->withAuth($buyerToken)
            ->postJson('/api/v1/trade-in/submit', ['model_id' => $model->model_id]);
        $requestId = $submitRes->json('data.request_id');

        // 2. Inspection & Valuation
        $startRes = $this->withAuth($inspectorToken)
            ->postJson('/api/inspector/inspections/start', ['request_id' => $requestId]);
        $inspectionId = $startRes->json('data.inspection_id');

        $valRes = $this->withAuth($inspectorToken)
            ->postJson("/api/inspector/inspections/{$inspectionId}/valuation", [
                'final_price' => 7000000,
                'valid_hours' => 48,
            ]);
        $valuationId = $valRes->json('data.valuation_id');

        // 3. Customer rejects valuation
        $respondRes = $this->withAuth($buyerToken)
            ->postJson("/api/v1/trade-in/{$requestId}/respond", [
                'decision' => 'REJECT',
            ]);

        $respondRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'decision' => 'REJECT',
                ],
            ]);

        $this->assertDatabaseHas('quote_decisions', [
            'valuation_id' => $valuationId,
            'user_decision' => 'REJECT',
        ]);
        $this->assertDatabaseHas('valuations', [
            'valuation_id' => $valuationId,
            'status' => 'REJECTED',
        ]);
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'status' => 'REJECTED',
        ]);

        $this->assertSame(0, Acquisition::where('valuation_id', $valuationId)->count());
        $this->assertSame(0, Payout::count());
    }

    public function test_customer_submits_trade_in_with_keh_three_step_questionnaire(): void
    {
        $token = $this->authenticate('buyer@reloop.vn');
        $model = ProductModel::firstOrFail();

        $response = $this->withAuth($token)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'cosmetic_condition' => 'LIKE_NEW_99',
                'screen_status' => 'ORIGINAL_INTACT',
                'battery_status' => 'HEALTH_ABOVE_85',
                'accessories' => 'FULL_BOX',
                'storage_gb' => 256,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Gửi yêu cầu thu mua máy cũ thành công.',
                'data' => [
                    'status' => 'SUBMITTED',
                    'cosmetic_condition' => 'LIKE_NEW_99',
                    'screen_status' => 'ORIGINAL_INTACT',
                    'battery_status' => 'HEALTH_ABOVE_85',
                    'accessories' => 'FULL_BOX',
                    'storage_gb' => 256,
                ],
            ]);

        $this->assertGreaterThan(0, (float) $response->json('data.preliminary_price'));
        $this->assertNotNull($response->json('data.quote_expires_at'));
        $this->assertNotNull($response->json('data.summary_selections'));

        // Check summary selections format
        $summary = $response->json('data.summary_selections');
        $this->assertSame('LIKE_NEW_99', $summary['cosmetic_condition']['code']);
        $this->assertStringContainsString('99%', $summary['cosmetic_condition']['label']);
        $this->assertSame('ORIGINAL_INTACT', $summary['screen_status']['code']);
        $this->assertSame('HEALTH_ABOVE_85', $summary['battery_status']['code']);
        $this->assertSame('FULL_BOX', $summary['accessories']['code']);

        $requestId = $response->json('data.request_id');
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $requestId,
            'status' => 'SUBMITTED',
            'cosmetic_condition' => 'LIKE_NEW_99',
            'screen_status' => 'ORIGINAL_INTACT',
            'battery_status' => 'HEALTH_ABOVE_85',
            'accessories' => 'FULL_BOX',
            'storage_gb' => 256,
        ]);
    }
}
