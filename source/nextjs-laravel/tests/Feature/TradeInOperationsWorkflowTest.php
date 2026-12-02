<?php

namespace Tests\Feature;

use App\Models\GradingPolicy;
use App\Models\ProductModel;
use App\Models\User;
use App\Services\AuthService;
use App\Services\BuyerService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TradeInOperationsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function asUser(string $email): void
    {
        Sanctum::actingAs(User::where('email', $email)->firstOrFail());
    }

    public function test_tracking_requires_login_and_does_not_disclose_another_buyers_details(): void
    {
        $this->seed(InitMasterDataSeeder::class);
        $owner = User::where('email', 'buyer@reloop.vn')->firstOrFail();
        $tradeIn = app(BuyerService::class)->createTradeInRequest($owner->user_id, ['model_id' => ProductModel::firstOrFail()->model_id]);
        $this->getJson('/api/v1/logistics/tracking/'.$tradeIn->tracking_code)->assertUnauthorized();
        app(AuthService::class)->register(['full_name' => 'Other buyer', 'email' => 'other-tracking@example.test', 'password' => 'secure-pass-123']);
        $this->asUser('other-tracking@example.test');
        $this->getJson('/api/v1/logistics/tracking/'.$tradeIn->tracking_code)->assertNotFound();
        $this->asUser('buyer@reloop.vn');
        $this->getJson('/api/v1/logistics/tracking/'.$tradeIn->tracking_code)->assertOk();
    }

    public function test_inspection_offer_and_rejection_create_trackable_return_to_confirmed_address(): void
    {
        $this->seed(InitMasterDataSeeder::class);
        $this->asUser('buyer@reloop.vn');
        $request = $this->postJson('/api/v1/trade-in/submit', [
            'model_id' => ProductModel::firstOrFail()->model_id, 'delivery_method' => 'DROP_OFF',
            'pickup_contact_name' => 'Người gửi', 'pickup_contact_phone' => '0901234567',
        ])->assertCreated();
        $id = $request->json('data.request_id');
        $this->getJson('/api/v1/trade-in')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/operations/trade-in')->assertForbidden();
        $this->postJson("/api/v1/trade-in/{$id}/logistics-status", ['status' => 'RETURNED', 'note' => 'Khách tự xác nhận vận hành.'])->assertForbidden();

        $this->asUser('inspector@reloop.vn');
        $this->postJson("/api/operations/trade-in/{$id}/status", ['status' => 'WAREHOUSE_RECEIVED', 'note' => 'Chưa có bàn giao hợp lệ'])->assertUnprocessable();
        foreach (['IN_TRANSIT', 'WAREHOUSE_RECEIVED'] as $status) {
            $this->postJson("/api/operations/trade-in/{$id}/status", ['status' => $status, 'note' => 'Đã kiểm tra biên nhận bàn giao.'])->assertOk();
        }
        $this->postJson("/api/operations/trade-in/{$id}/inspect", [
            'final_price' => 4800000, 'policy_id' => GradingPolicy::firstOrFail()->policy_id,
            'results' => [['component_name' => 'Pin', 'pass_status' => false, 'note' => 'Pin hao mòn, dung lượng thực tế 80%.']],
        ])->assertCreated();

        $this->asUser('buyer@reloop.vn');
        $this->getJson("/api/v1/trade-in/{$id}")->assertOk()->assertJsonPath('data.final_offer.final_price', '4800000');
        $this->postJson("/api/v1/trade-in/{$id}/respond", [
            'decision' => 'REJECT', 'rejection_reason' => 'Muốn nhận lại thiết bị.',
            'return_address' => '20 Nguyễn Huệ, TP.HCM', 'return_contact_name' => 'Người nhận', 'return_contact_phone' => '0909876543',
        ])->assertOk()->assertJsonPath('data.reverse_shipment.return_address', '20 Nguyễn Huệ, TP.HCM');
        $this->postJson("/api/v1/trade-in/{$id}/respond", ['decision' => 'REJECT'])->assertUnprocessable();

        $this->asUser('admin@reloop.vn');
        foreach (['RETURN_IN_TRANSIT', 'RETURNED'] as $status) {
            $this->postJson("/api/operations/trade-in/{$id}/status", ['status' => $status, 'note' => 'Đã đối chiếu bàn giao trả máy.'])->assertOk();
        }
        $this->assertDatabaseHas('reverse_shipments', ['request_id' => $id, 'status' => 'RETURNED', 'recipient_phone' => '0909876543']);
        $this->assertDatabaseHas('custody_records', ['request_id' => $id, 'holder_type' => 'CUSTOMER', 'status' => 'RETURNED']);
    }
}
