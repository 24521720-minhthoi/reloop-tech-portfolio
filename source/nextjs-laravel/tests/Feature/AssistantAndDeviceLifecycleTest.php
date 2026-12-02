<?php

namespace Tests\Feature;

use App\Models\CustodyRecord;
use App\Models\DeviceIdentifier;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\GradeAssessment;
use App\Models\GradingPolicy;
use App\Models\Inspection;
use App\Models\LifecycleCycle;
use App\Models\PassportVersion;
use App\Models\ProductModel;
use App\Models\TestResult;
use App\Models\TradeInRequest;
use App\Models\User;
use App\Services\DeviceLifecycleService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantAndDeviceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    public function test_assistant_reads_device_passport_and_answers_technical_questions(): void
    {
        $fixture = $this->createDeviceFixture();
        $buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail();

        $response = $this->actingAs($buyer, 'sanctum')->postJson('/api/v1/assistant/chat-passport', [
            'device_passport_id' => $fixture['passport']->passport_id,
            'question' => 'Máy này pin còn bao nhiêu và đã thay linh kiện gì chưa?',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.grounded', true)
            ->assertJsonPath('data.data_available.battery_test', true)
            ->assertJsonPath('data.data_available.component_history', true)
            ->assertJsonPath('data.sources.passport_version', 1)
            ->assertJsonPath('data.grade_code', 'GRADE_A')
            ->assertJsonPath('data.grade_label_vn', 'Cũ đẹp');
        $this->assertStringContainsString('85%', $response->json('data.answer'));
        $this->assertStringContainsString('Màn hình', $response->json('data.answer'));
    }

    public function test_device_unit_reentering_trade_in_starts_second_lifecycle_with_anonymized_history(): void
    {
        $fixture = $this->createDeviceFixture();
        $oldCycle = $fixture['cycle'];
        $oldVersion = $fixture['version'];
        $oldCustody = CustodyRecord::create([
            'device_unit_id' => $fixture['device']->device_unit_id,
            'holder_type' => 'USER',
            'holder_id' => User::where('email', 'buyer@reloop.vn')->value('user_id'),
        ]);
        $serial = $fixture['identifier']->serial_number;
        $imei = $fixture['identifier']->imei;

        $result = app(DeviceLifecycleService::class)->startSecondLife(
            $fixture['device']->device_unit_id,
            ['grade' => 'GRADE_B', 'origin' => 'SECOND_TRADE_IN']
        );

        $this->assertSame($serial, $fixture['device']->identifiers()->first()->serial_number);
        $this->assertSame($imei, $fixture['device']->identifiers()->first()->imei);
        $this->assertSame(2, $result['cycle']->cycle_number);
        $this->assertSame('ACTIVE', $result['version']->status);
        $this->assertSame(2, $result['version']->version_number);
        $this->assertSame('FROZEN', $oldVersion->fresh()->status);
        $this->assertNotNull($oldVersion->fresh()->frozen_at);
        $this->assertSame('COMPLETED', $oldCycle->fresh()->status);
        $this->assertSame('ANONYMIZED', $oldCustody->fresh()->holder_type);
        $this->assertNotNull($oldCustody->fresh()->anonymized_at);
        $this->assertSame($fixture['device']->device_unit_id, $oldCustody->fresh()->holder_id);
    }

    private function createDeviceFixture(): array
    {
        $model = ProductModel::firstOrFail();
        $device = DeviceUnit::create([
            'model_id' => $model->model_id,
            'ownership_status' => 'COMPANY',
            'physical_status' => 'IN_STOCK',
        ]);
        $identifier = DeviceIdentifier::create([
            'device_unit_id' => $device->device_unit_id,
            'serial_number' => 'R22-SERIAL-001',
            'imei' => 'R22-IMEI-001',
        ]);
        $passport = DevicePassport::create([
            'device_unit_id' => $device->device_unit_id,
            'current_version' => 1,
            'status' => 'VERIFIED',
        ]);
        $cycle = LifecycleCycle::create([
            'device_unit_id' => $device->device_unit_id,
            'cycle_number' => 1,
            'current_stage' => 'SOLD',
            'status' => 'COMPLETED',
        ]);
        $request = TradeInRequest::create([
            'user_id' => User::where('email', 'buyer@reloop.vn')->value('user_id'),
            'model_id' => $model->model_id,
            'status' => 'VALUATED',
            'preliminary_price' => 5000000,
        ]);
        $inspector = User::where('email', 'inspector@reloop.vn')->firstOrFail();
        $inspection = Inspection::create([
            'request_id' => $request->request_id,
            'inspector_id' => $inspector->user_id,
            'status' => 'COMPLETED',
        ]);
        TestResult::create([
            'inspection_id' => $inspection->inspection_id,
            'component_name' => 'Pin',
            'pass_status' => true,
            'note' => 'Dung lượng pin còn 85%',
        ]);
        TestResult::create([
            'inspection_id' => $inspection->inspection_id,
            'component_name' => 'Màn hình',
            'pass_status' => true,
            'note' => 'Đã thay linh kiện màn hình chính hãng',
        ]);
        $policy = GradingPolicy::firstOrFail();
        GradeAssessment::create([
            'inspection_id' => $inspection->inspection_id,
            'policy_id' => $policy->policy_id,
            'grade_code' => 'GRADE_A',
        ]);
        $version = PassportVersion::create([
            'passport_id' => $passport->passport_id,
            'lifecycle_cycle_id' => $cycle->cycle_id,
            'version_number' => 1,
            'status' => 'ACTIVE',
            'snapshot_data' => [
                'trade_in_request_id' => $request->request_id,
                'device_passport_code' => 'R22-PASS-001',
                'grade' => 'GRADE_A',
            ],
        ]);

        return compact('device', 'identifier', 'passport', 'cycle', 'version');
    }
}
