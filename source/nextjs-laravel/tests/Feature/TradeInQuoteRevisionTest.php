<?php
namespace Tests\Feature;

use App\Events\TradeInQuoteUpdated;
use App\Models\{Acquisition, Inspection, InspectionChatMessage, Payout, ProductModel, TradeInRequest, User, Valuation};
use App\Services\InspectorService;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TradeInQuoteRevisionTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(InitMasterDataSeeder::class); Event::fake([TradeInQuoteUpdated::class]); }
    private function actor(string $role): User
    {
        $user = User::where('email', strtolower($role).'@reloop.vn')->firstOrFail(); Sanctum::actingAs($user, [$role]); return $user;
    }
    private function quote(): Valuation
    {
        $buyer = $this->actor('BUYER'); $inspector = User::where('email', 'inspector@reloop.vn')->firstOrFail();
        $trade = TradeInRequest::create(['user_id' => $buyer->user_id, 'model_id' => ProductModel::firstOrFail()->model_id, 'status' => 'INSPECTING', 'logistics_status' => 'IN_INSPECTION', 'preliminary_price' => 9000000]);
        $inspection = Inspection::create(['request_id' => $trade->request_id, 'inspector_id' => $inspector->user_id, 'status' => 'IN_PROGRESS']);
        return app(InspectorService::class)->issueValuation($inspection->inspection_id, 8000000);
    }
    private function revision(Valuation $quote, int $amount = 8500000): array
    {
        return ['expected_valuation_id' => $quote->valuation_id, 'final_price' => $amount, 'reason' => 'Verified the supplied accessories and corrected the valuation.', 'confirmed' => true];
    }
    public function test_revision_keeps_original_price_and_audits_actor_reason_and_customer_visible_history(): void
    {
        $first = $this->quote(); $admin = $this->actor('ADMIN');
        $new = $this->postJson('/api/admin/trade-in/'.$first->request_id.'/quotes', $this->revision($first))->assertCreated()->assertJsonPath('data.revision_number', 2)->assertJsonPath('data.final_price', '8500000')->json('data.valuation_id');
        $this->assertDatabaseHas('valuations', ['valuation_id' => $first->valuation_id, 'final_price' => 8000000, 'status' => 'SUPERSEDED']);
        $this->assertDatabaseHas('valuations', ['valuation_id' => $new, 'previous_valuation_id' => $first->valuation_id, 'issued_by' => $admin->user_id, 'issuer_name' => $admin->full_name, 'status' => 'PENDING']);
        $this->assertDatabaseCount('payouts', 0); $this->assertDatabaseCount('acquisitions', 0);
        $this->assertDatabaseHas('trade_in_trackings', ['request_id' => $first->request_id, 'title' => 'Đã điều chỉnh báo giá thu mua']);
        $this->assertTrue(InspectionChatMessage::where('request_id', $first->request_id)->where('body', 'like', '%8.500.000%')->exists());
        $this->actor('BUYER'); $this->getJson('/api/v1/trade-in/'.$first->request_id)->assertOk()->assertJsonPath('data.final_offer.valuation_id', $new)->assertJsonCount(2, 'data.quote_history')->assertJsonPath('data.quote_history.1.final_price', '8000000');
        $this->getJson('/api/trade-in-quotes/'.$first->request_id)->assertOk()->assertJsonPath('data.can_revise', false)->assertJsonCount(2, 'data.history');
    }
    public function test_customer_can_only_accept_or_reject_the_latest_explicit_quote_even_through_legacy_routes(): void
    {
        $first = $this->quote(); $this->actor('ADMIN');
        $new = $this->postJson('/api/admin/trade-in/'.$first->request_id.'/quotes', $this->revision($first))->assertCreated()->json('data.valuation_id');
        $this->actor('BUYER');
        foreach (['ACCEPT', 'REJECT'] as $decision) {
            $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['decision' => $decision, 'valuation_id' => $first->valuation_id])->assertUnprocessable();
            $this->postJson('/api/buyer/trade-in/'.$first->valuation_id.'/respond', ['decision' => $decision])->assertUnprocessable();
        }
        $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['decision' => 'ACCEPT'])->assertUnprocessable();
        $this->assertDatabaseCount('quote_decisions', 0); $this->assertDatabaseCount('payouts', 0); $this->assertDatabaseCount('reverse_shipments', 0);
        $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['decision' => 'ACCEPT', 'valuation_id' => $new])->assertOk()->assertJsonPath('data.payout.amount', '8500000');
        $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['decision' => 'ACCEPT', 'valuation_id' => $new])->assertUnprocessable();
        $this->assertDatabaseCount('quote_decisions', 1); $this->assertDatabaseCount('payouts', 1);
        $this->actor('ADMIN'); $path = '/api/admin/trade-in/'.$first->request_id.'/quotes';
        $this->postJson($path, ['expected_valuation_id' => $new, ...array_diff_key($this->revision($first, 9000000), ['expected_valuation_id' => true])])->assertUnprocessable();
    }
    public function test_only_admin_can_revise_and_stale_admin_forms_cannot_overwrite_newer_quotes(): void
    {
        $first = $this->quote(); $path = '/api/admin/trade-in/'.$first->request_id.'/quotes';
        $this->postJson($path, $this->revision($first))->assertForbidden();
        $this->actor('INSPECTOR'); $this->getJson('/api/trade-in-quotes/'.$first->request_id)->assertOk()->assertJsonPath('data.can_revise', false);
        $this->postJson($path, $this->revision($first))->assertForbidden();
        $this->postJson('/api/inspector/inspections/'.$first->inspection_id.'/valuation', ['final_price' => 9000000])->assertUnprocessable();
        $this->postJson('/api/inspector/inspections/start', ['request_id' => $first->request_id])->assertUnprocessable();
        $this->actor('ADMIN');
        $this->postJson($path, [...$this->revision($first), 'confirmed' => false])->assertUnprocessable();
        $this->postJson($path, $this->revision($first, 8000000))->assertUnprocessable();
        $this->postJson($path, $this->revision($first))->assertCreated();
        $this->postJson($path, $this->revision($first, 8700000))->assertUnprocessable();
        $this->assertDatabaseCount('valuations', 2);
    }
    public function test_expired_quote_can_be_reissued_without_auto_acceptance_and_old_expiry_cannot_expire_new_quote(): void
    {
        $first = $this->quote(); $this->travel(49)->hours(); $this->actor('BUYER');
        $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['decision' => 'ACCEPT', 'valuation_id' => $first->valuation_id])->assertUnprocessable();
        $this->assertDatabaseHas('trade_in_requests', ['request_id' => $first->request_id, 'status' => 'EXPIRED']);
        $this->actor('ADMIN'); $newId = $this->postJson('/api/admin/trade-in/'.$first->request_id.'/quotes', $this->revision($first, 8000000))->assertCreated()->assertJsonPath('data.final_price', '8000000')->json('data.valuation_id');
        $this->assertTrue(Valuation::findOrFail($newId)->expired_at->greaterThan(now()->addHours(47)));
        $this->actor('BUYER'); $this->postJson('/api/v1/trade-in/'.$first->valuation_id.'/respond', ['decision' => 'ACCEPT'])->assertUnprocessable();
        $this->assertDatabaseHas('trade_in_requests', ['request_id' => $first->request_id, 'status' => 'VALUATED']);
        $this->assertDatabaseHas('valuations', ['valuation_id' => $newId, 'status' => 'PENDING']);
        $this->assertDatabaseCount('payouts', 0);
    }
    public function test_rejecting_revised_quote_returns_device_and_permanently_blocks_further_price_changes(): void
    {
        $first = $this->quote(); $this->actor('ADMIN');
        $new = $this->postJson('/api/admin/trade-in/'.$first->request_id.'/quotes', $this->revision($first))->assertCreated()->json('data.valuation_id');
        $this->actor('BUYER'); $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['valuation_id' => $new, 'decision' => 'REJECT', 'return_address' => 'Verified return address', 'return_contact_name' => 'Owner', 'return_contact_phone' => '0901234567'])->assertOk()->assertJsonPath('data.reverse_shipment.valuation_id', $new);
        $this->actor('ADMIN'); $this->postJson('/api/admin/trade-in/'.$first->request_id.'/quotes', [...$this->revision($first), 'expected_valuation_id' => $new])->assertUnprocessable();
        $this->assertDatabaseCount('payouts', 0); $this->assertDatabaseCount('reverse_shipments', 1);
    }
    public function test_unrelated_customer_or_inspector_cannot_read_quote_history_and_chat_agreement_does_not_create_payout(): void
    {
        $first = $this->quote(); $this->actor('BUYER');
        $this->postJson('/api/inspection-chat/'.$first->request_id.'/messages', ['client_id' => (string) \Illuminate\Support\Str::uuid(), 'body' => 'OK, chot gia nhe'])->assertCreated();
        $this->assertDatabaseCount('payouts', 0); $this->assertDatabaseCount('quote_decisions', 0);
        $stranger = User::create(['full_name' => 'Unrelated user', 'email' => 'quote-stranger@example.test', 'password_hash' => bcrypt('test-password'), 'status' => 'ACTIVE']);
        Sanctum::actingAs($stranger); $this->getJson('/api/trade-in-quotes/'.$first->request_id)->assertForbidden();
        $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['valuation_id' => $first->valuation_id, 'decision' => 'ACCEPT'])->assertForbidden();
    }
    public function test_payout_reconciliation_rejects_amount_mismatch_with_confirmed_quote(): void
    {
        $first = $this->quote(); $this->actor('BUYER');
        $payoutId = $this->postJson('/api/v1/trade-in/'.$first->request_id.'/respond', ['valuation_id' => $first->valuation_id, 'decision' => 'ACCEPT'])->assertOk()->json('data.payout.payout_id');
        Payout::whereKey($payoutId)->update(['amount' => 1]); $this->actor('ADMIN');
        $this->postJson('/api/admin/payouts/'.$payoutId.'/reconcile', ['serial_number' => 'QUOTE-TEST-SERIAL', 'payment_reference' => 'QUOTE-TEST-REF'])->assertUnprocessable();
        $this->assertDatabaseHas('payouts', ['payout_id' => $payoutId, 'status' => 'PENDING']);
        $this->assertDatabaseCount('device_units', 0);
    }
}
