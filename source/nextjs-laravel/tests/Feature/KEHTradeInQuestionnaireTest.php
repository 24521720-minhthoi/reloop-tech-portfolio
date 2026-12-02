<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\TradeInRequest;
use App\Services\ValuationService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KEHTradeInQuestionnaireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    private function authenticateBuyer(): string
    {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        $response = $this->postJson('/api/auth/login', [
            'email' => 'buyer@reloop.vn',
            'password' => '12345678',
        ]);

        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $response->json('data.access_token');
    }

    /**
     * Test 3-step KEH questionnaire submission returns preliminary valuation and summary selections.
     */
    public function test_submit_three_step_keh_questionnaire_success(): void
    {
        $token = $this->authenticateBuyer();
        $model = ProductModel::firstOrFail();

        $payload = [
            'model_id' => $model->model_id,
            'cosmetic_condition' => ValuationService::COSMETIC_LIKE_NEW_99,
            'screen_status' => ValuationService::SCREEN_ORIGINAL_INTACT,
            'battery_status' => ValuationService::BATTERY_HEALTH_ABOVE_85,
            'accessories' => ValuationService::ACCESSORY_FULL_BOX,
            'storage_gb' => 256,
        ];

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/trade-in/submit', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Gửi yêu cầu thu mua máy cũ thành công.',
                'data' => [
                    'status' => 'SUBMITTED',
                    'cosmetic_condition' => ValuationService::COSMETIC_LIKE_NEW_99,
                    'screen_status' => ValuationService::SCREEN_ORIGINAL_INTACT,
                    'battery_status' => ValuationService::BATTERY_HEALTH_ABOVE_85,
                    'accessories' => ValuationService::ACCESSORY_FULL_BOX,
                    'storage_gb' => 256,
                ],
            ]);

        $data = $response->json('data');
        $this->assertGreaterThan(0, (float) $data['preliminary_price']);
        $this->assertNotEmpty($data['quote_expires_at']);

        // Assert summary selections
        $summary = $data['summary_selections'];
        $this->assertArrayHasKey('cosmetic_condition', $summary);
        $this->assertArrayHasKey('screen_status', $summary);
        $this->assertArrayHasKey('battery_status', $summary);
        $this->assertArrayHasKey('accessories', $summary);
        $this->assertSame(ValuationService::COSMETIC_LIKE_NEW_99, $summary['cosmetic_condition']['code']);
        $this->assertStringContainsString('99%', $summary['cosmetic_condition']['label']);

        // Assert Database persistence
        $this->assertDatabaseHas('trade_in_requests', [
            'request_id' => $data['request_id'],
            'model_id' => $model->model_id,
            'cosmetic_condition' => ValuationService::COSMETIC_LIKE_NEW_99,
            'screen_status' => ValuationService::SCREEN_ORIGINAL_INTACT,
            'battery_status' => ValuationService::BATTERY_HEALTH_ABOVE_85,
            'accessories' => ValuationService::ACCESSORY_FULL_BOX,
            'storage_gb' => 256,
            'status' => 'SUBMITTED',
        ]);
    }

    /**
     * Test instant estimate endpoint returns calculation without saving to database.
     */
    public function test_instant_estimate_endpoint_does_not_persist(): void
    {
        $token = $this->authenticateBuyer();
        $model = ProductModel::firstOrFail();
        $initialCount = TradeInRequest::count();

        $payload = [
            'model_id' => $model->model_id,
            'cosmetic_condition' => ValuationService::COSMETIC_MINOR_SCRATCH_98,
            'screen_status' => ValuationService::SCREEN_SCRATCHED,
            'battery_status' => ValuationService::BATTERY_HEALTH_BELOW_85,
            'accessories' => ValuationService::ACCESSORY_CABLE_ONLY,
            'storage_gb' => 128,
        ];

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/trade-in/estimate', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Tính giá sơ bộ tức thì thành công.',
            ]);

        $data = $response->json('data');
        $this->assertGreaterThan(0, (float) $data['preliminary_price']);
        $this->assertNotNull($data['quote_expires_at']);
        $this->assertNotNull($data['summary_selections']);

        // Verify no record was inserted
        $this->assertSame($initialCount, TradeInRequest::count());
    }

    /**
     * Test valuation engine calculates lower prices for worse condition.
     */
    public function test_valuation_engine_price_differentiation(): void
    {
        $token = $this->authenticateBuyer();
        $model = ProductModel::firstOrFail();

        // 1. Pristine condition
        $pristineRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/trade-in/estimate', [
                'model_id' => $model->model_id,
                'cosmetic_condition' => ValuationService::COSMETIC_LIKE_NEW_99,
                'screen_status' => ValuationService::SCREEN_ORIGINAL_INTACT,
                'battery_status' => ValuationService::BATTERY_HEALTH_ABOVE_85,
                'accessories' => ValuationService::ACCESSORY_FULL_BOX,
                'storage_gb' => 256,
            ]);

        // 2. Damaged condition
        $damagedRes = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/trade-in/estimate', [
                'model_id' => $model->model_id,
                'cosmetic_condition' => ValuationService::COSMETIC_DENTED_88,
                'screen_status' => ValuationService::SCREEN_REPLACED,
                'battery_status' => ValuationService::BATTERY_HEALTH_BELOW_85,
                'accessories' => ValuationService::ACCESSORY_NO_ACCESSORY,
                'storage_gb' => 256,
            ]);

        $pristinePrice = (float) $pristineRes->json('data.preliminary_price');
        $damagedPrice = (float) $damagedRes->json('data.preliminary_price');

        $this->assertGreaterThan($damagedPrice, $pristinePrice);
    }

    /**
     * Test validation rejects invalid questionnaire options.
     */
    public function test_invalid_questionnaire_options_fail_validation(): void
    {
        $token = $this->authenticateBuyer();
        $model = ProductModel::firstOrFail();

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/trade-in/submit', [
                'model_id' => $model->model_id,
                'cosmetic_condition' => 'INVALID_GRADE_100',
                'screen_status' => 'BROKEN_INTO_PIECES',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['cosmetic_condition', 'screen_status']);
    }
}
