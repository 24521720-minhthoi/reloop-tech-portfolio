<?php
namespace Tests\Feature;

use App\Events\InspectionChatMessageSent;
use App\Models\{CompensationVoucher, DevicePassport, DeviceUnit, Dispute, Inspection, Listing, Order, OrderFulfillment, OrderItem, PassportVersion, ProductModel, ProductReview, Role, TradeInRequest, User, UserRole};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Broadcast, Event, Storage};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommunitySupportTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\CompletesCustomerRefunds;
    protected function setUp(): void { parent::setUp(); $this->seed(InitMasterDataSeeder::class); Storage::fake('local'); }
    private function actor(string $role): User
    {
        $user = User::where('email', ['ADMIN' => 'admin@reloop.vn', 'INSPECTOR' => 'inspector@reloop.vn', 'BUYER' => 'buyer@reloop.vn'][$role])->firstOrFail();
        Sanctum::actingAs($user, [$role]); return $user;
    }
    private function outsider(): User
    {
        $user = User::create(['full_name' => 'Other customer', 'email' => Str::random(8).'@example.test', 'password_hash' => bcrypt('12345678'), 'status' => 'ACTIVE']);
        UserRole::create(['user_id' => $user->user_id, 'role_id' => Role::where('role_code', 'BUYER')->first()->role_id]);
        return $user;
    }
    private function photo(): UploadedFile { return UploadedFile::fake()->createWithContent('proof.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=')); }
    private function trade(bool $started = true): TradeInRequest
    {
        $trade = TradeInRequest::create(['user_id' => User::where('email', 'buyer@reloop.vn')->first()->user_id, 'model_id' => ProductModel::first()->model_id, 'status' => 'INSPECTING', 'logistics_status' => 'IN_INSPECTION', 'preliminary_price' => 8000000, 'tracking_code' => 'RLT-SP-'.Str::random(6)]);
        if ($started) Inspection::create(['request_id' => $trade->request_id, 'inspector_id' => User::where('email', 'inspector@reloop.vn')->first()->user_id, 'status' => 'IN_PROGRESS']);
        else $trade->update(['status' => 'RECEIVED', 'logistics_status' => 'WAREHOUSE_RECEIVED']);
        return $trade;
    }
    private function purchase(bool $delivered = true): OrderItem
    {
        $device = DeviceUnit::create(['model_id' => ProductModel::first()->model_id, 'ownership_status' => 'CUSTOMER', 'physical_status' => 'SOLD']);
        $passport = DevicePassport::create(['device_unit_id' => $device->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
        $version = PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A']]);
        $listing = Listing::create(['device_unit_id' => $device->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'Verified device', 'price' => 9000000, 'status' => 'SOLD']);
        $order = Order::create(['buyer_id' => User::where('email', 'buyer@reloop.vn')->first()->user_id, 'total_amount' => 9000000, 'status' => 'PAID']);
        \App\Models\Payment::create(['order_id'=>$order->order_id,'total_amount'=>9000000,'payment_method'=>'BANKING','status'=>'PAID']);
        if ($delivered) OrderFulfillment::create(['order_id' => $order->order_id, 'status' => 'DELIVERED', 'events' => []]);
        return OrderItem::create(['order_id' => $order->order_id, 'listing_id' => $listing->listing_id, 'passport_version_id' => $version->version_id, 'product_name' => 'Verified device', 'price_at_purchase' => 9000000, 'unit_price' => 9000000]);
    }
    private function c2bCase(TradeInRequest $trade): string
    {
        $this->actor('BUYER');
        return $this->postJson('/api/buyer/disputes', ['kind' => 'C2B', 'request_id' => $trade->request_id, 'reason' => 'PAYOUT_DELAY', 'title' => 'Please check delayed payout', 'description' => 'Please verify the payment timeline for my submitted device.'])->assertCreated()->json('data.dispute_id');
    }
    public function test_chat_is_private_idempotent_and_terminal_state_is_read_only(): void
    {
        Event::fake([InspectionChatMessageSent::class]); $trade = $this->trade(); $buyer = $this->actor('BUYER');
        $path = '/api/inspection-chat/'.$trade->request_id;
        $message = ['client_id' => (string) Str::uuid(), 'body' => 'Please show the scratch'];
        $first = $this->postJson($path.'/messages', $message)->assertCreated()->json('data.id');
        $this->postJson($path.'/messages', $message)->assertCreated()->assertJsonPath('data.id', $first);
        $this->assertDatabaseCount('inspection_chat_messages', 1);
        $this->getJson($path)->assertOk()->assertJsonPath('data.room.writable', true)->assertJsonCount(1, 'data.messages');
        Event::assertDispatched(InspectionChatMessageSent::class);
        Sanctum::actingAs($this->outsider(), ['BUYER']); $this->getJson($path)->assertForbidden();
        $this->actor('INSPECTOR'); $this->postJson($path.'/messages', ['client_id' => (string) Str::uuid(), 'body' => 'Battery tested at 89%'])->assertCreated();
        $this->postJson($path.'/heartbeat', ['last_read_id' => 99999])->assertOk()->assertJsonPath('data.inspector.online', true);
        $trade->update(['status' => 'PAID_OUT']); $this->actor('BUYER');
        $this->getJson($path)->assertOk()->assertJsonPath('data.room.closed', true)->assertJsonPath('data.room.writable', false);
        $this->postJson($path.'/messages', ['client_id' => (string) Str::uuid(), 'body' => 'Late message'])->assertUnprocessable();
        $trade->update(['status' => 'REJECTED', 'logistics_status' => 'RETURNED']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.room.writable', false);
    }
    public function test_private_channel_authorization_and_message_attachments_do_not_leak(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => 'test-app']);
        Broadcast::purge('reverb'); require base_path('routes/channels.php'); Event::fake([InspectionChatMessageSent::class]);
        $trade = $this->trade(); $this->actor('INSPECTOR');
        $response = $this->postJson('/api/inspection-chat/'.$trade->request_id.'/messages', ['client_id' => (string) Str::uuid(), 'attachments' => [$this->photo()]])->assertCreated()->assertJsonMissingPath('data.attachments.0.path');
        $file = $response->json('data.attachments.0.url');
        $this->actor('BUYER'); $this->get('/api'.$file)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $channel = ['socket_id' => '123.456', 'channel_name' => 'private-trade-in-order.'.$trade->request_id];
        $this->postJson('/api/broadcasting/auth', $channel)->assertOk()->assertJsonStructure(['auth']);
        Sanctum::actingAs($this->outsider(), ['BUYER']); $this->get('/api'.$file)->assertForbidden();
        $this->postJson('/api/broadcasting/auth', $channel)->assertForbidden();
    }
    public function test_review_requires_received_purchase_then_moderation_controls_public_visibility(): void
    {
        $item = $this->purchase(false); $this->actor('BUYER');
        $body = ['order_item_id' => $item->order_item_id, 'rating' => 2, 'title' => 'Actual device experience', 'body' => 'Battery life did not meet my expectations.', 'media' => [$this->photo()]];
        $this->postJson('/api/buyer/reviews', $body)->assertUnprocessable();
        OrderFulfillment::create(['order_id' => $item->order_id, 'status' => 'DELIVERED', 'events' => []]);
        Sanctum::actingAs($this->outsider(), ['BUYER']); $this->postJson('/api/buyer/reviews', $body)->assertForbidden();
        $this->actor('BUYER');
        $review = $this->postJson('/api/buyer/reviews', $body)->assertCreated()->assertJsonPath('data.status', 'PENDING')->json('data.review_id');
        $this->postJson('/api/buyer/reviews', $body)->assertUnprocessable();
        $this->getJson('/api/reviews/listing/'.$item->listing_id)->assertOk()->assertJsonPath('data.summary.total', 0);
        $this->getJson('/api/reviews/highlights')->assertOk()->assertJsonCount(0, 'data.reviews')->assertJsonPath('data.summary.total', 0);
        $this->actor('ADMIN'); $this->postJson('/api/admin/reviews/'.$review.'/moderate', ['status' => 'APPROVED'])->assertOk();
        $this->postJson('/api/admin/reviews/'.$review.'/reply', ['reply' => 'ReLoop will contact you to inspect the battery.'])->assertOk();
        $this->getJson('/api/reviews/listing/'.$item->listing_id)->assertOk()->assertJsonPath('data.summary.average', 2)->assertJsonPath('data.summary.positive_percent', 0)->assertJsonPath('data.page.data.0.verified_purchase', true)->assertJsonMissingPath('data.page.data.0.customer_email');
        $this->getJson('/api/reviews/highlights')->assertOk()->assertJsonPath('data.summary.average', 2)->assertJsonPath('data.reviews.0.rating', 2)->assertJsonPath('data.reviews.0.verified_purchase', true)->assertJsonMissingPath('data.reviews.0.customer_email')->assertJsonMissingPath('data.reviews.0.moderation_note');
        $this->postJson('/api/admin/reviews/'.$review.'/moderate', ['status' => 'HIDDEN', 'note' => 'Moderation reason is recorded'])->assertOk();
        Sanctum::actingAs($this->outsider(), ['BUYER']);
        $this->getJson('/api/reviews/listing/'.$item->listing_id)->assertJsonPath('data.summary.total', 0);
        $this->getJson('/api/reviews/highlights')->assertJsonCount(0, 'data.reviews')->assertJsonPath('data.summary.total', 0);
        $this->get('/api/reviews/'.$review.'/media/0')->assertForbidden();
    }
    public function test_customer_can_create_c2b_dispute_without_being_forced_into_a_return(): void
    {
        $trade = $this->trade(); $id = $this->c2bCase($trade);
        $this->getJson('/api/disputes/'.$id)->assertOk()->assertJsonPath('data.kind', 'C2B')->assertJsonPath('data.status', 'OPEN')->assertJsonPath('data.order_return_id', null);
        $this->postJson('/api/buyer/disputes', ['kind' => 'C2B', 'request_id' => $trade->request_id, 'reason' => 'PAYOUT_DELAY', 'title' => 'Duplicate support request', 'description' => 'This request duplicates an existing active case.'])->assertUnprocessable();
        Sanctum::actingAs($this->outsider(), ['BUYER']); $this->getJson('/api/disputes/'.$id)->assertForbidden();
        $this->actor('INSPECTOR'); $this->getJson('/api/operations/disputes')->assertOk()->assertJsonPath('data.total', 1);
        $this->postJson('/api/disputes/'.$id.'/messages', ['client_id' => (string) Str::uuid(), 'body' => 'Inspection results are available for verification.'])->assertCreated();
        $this->postJson('/api/admin/disputes/'.$id.'/resolve', ['resolution' => 'EXPLANATION', 'note' => 'Inspector cannot resolve an administrative case.'])->assertForbidden();
    }
    public function test_wallet_compensation_is_atomic_bounded_and_cannot_be_credited_twice(): void
    {
        $id = $this->c2bCase($this->trade()); $this->actor('ADMIN');
        $path = '/api/admin/disputes/'.$id.'/resolve';
        $this->postJson($path, ['resolution' => 'WALLET_CREDIT', 'amount' => 9000000, 'note' => 'This amount exceeds the documented device value.'])->assertUnprocessable();
        $this->postJson($path, ['resolution' => 'WALLET_CREDIT', 'amount' => 500000, 'note' => 'Compensation approved after inspection and verification.'])->assertOk()->assertJsonPath('data.status', 'RESOLVED');
        $this->postJson($path, ['resolution' => 'WALLET_CREDIT', 'amount' => 500000, 'note' => 'Second compensation attempt must be blocked.'])->assertUnprocessable();
        $this->assertDatabaseCount('wallet_entries', 1);
        $this->actor('BUYER'); $this->getJson('/api/buyer/wallet')->assertOk()->assertJsonPath('data.balance', 500000);
        $this->postJson('/api/disputes/'.$id.'/messages', ['client_id' => (string) Str::uuid(), 'body' => 'Closed case message'])->assertUnprocessable();
    }
    public function test_voucher_belongs_to_customer_and_can_be_redeemed_only_once(): void
    {
        $id = $this->c2bCase($this->trade()); $this->actor('ADMIN');
        $this->postJson('/api/admin/disputes/'.$id.'/resolve', ['resolution' => 'VOUCHER', 'amount' => 200000, 'note' => 'A voucher is issued after verified service delay.'])->assertOk();
        $code = CompensationVoucher::where('dispute_id', $id)->firstOrFail()->code;
        Sanctum::actingAs($this->outsider(), ['BUYER']); $this->postJson('/api/buyer/wallet/redeem', ['code' => $code])->assertNotFound();
        $this->actor('BUYER'); $this->postJson('/api/buyer/wallet/redeem', ['code' => $code])->assertOk()->assertJsonPath('data.balance_after', 200000);
        $this->postJson('/api/buyer/wallet/redeem', ['code' => $code])->assertUnprocessable(); $this->assertDatabaseCount('wallet_entries', 1);
    }
    public function test_legacy_purchase_price_bounds_b2c_compensation(): void
    {
        $item = $this->purchase(); $item->update(['unit_price' => null]); $this->actor('BUYER');
        $id = $this->postJson('/api/buyer/disputes', ['kind' => 'B2C', 'order_id' => $item->order_id, 'listing_id' => $item->listing_id, 'reason' => 'OTHER', 'title' => 'Legacy purchase needs support', 'description' => 'Please verify compensation against the original purchase price.'])->assertCreated()->json('data.dispute_id');
        $this->getJson('/api/disputes/'.$id)->assertOk()->assertJsonPath('data.device_value', 9000000);
        $this->actor('ADMIN'); $path = '/api/admin/disputes/'.$id.'/resolve';
        $this->postJson($path, ['resolution' => 'WALLET_CREDIT', 'amount' => 9000001, 'note' => 'Compensation exceeds the original purchase price.'])->assertUnprocessable();
        $this->postJson($path, ['resolution' => 'WALLET_CREDIT', 'amount' => 100000, 'note' => 'Compensation uses the documented original purchase price.'])->assertOk()->assertJsonPath('data.status', 'RESOLVED');
        $this->actor('BUYER'); $this->getJson('/api/buyer/wallet')->assertOk()->assertJsonPath('data.balance', 100000);
        $this->assertDatabaseCount('wallet_entries', 1);
    }
    public function test_rejection_needs_staff_evidence_and_proof_is_private(): void
    {
        $id = $this->c2bCase($this->trade()); $this->actor('ADMIN');
        $data = ['resolution' => 'REJECT', 'note' => 'Inspection evidence confirms the original component.'];
        $this->postJson('/api/admin/disputes/'.$id.'/resolve', $data)->assertUnprocessable();
        $data['evidence'] = [$this->photo()]; $this->postJson('/api/admin/disputes/'.$id.'/resolve', $data)->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->actor('BUYER'); $detail = $this->getJson('/api/disputes/'.$id)->assertOk(); $url = $detail->json('data.messages.1.attachments.0.url');
        $this->get('/api'.$url)->assertOk(); Sanctum::actingAs($this->outsider(), ['BUYER']); $this->get('/api'.$url)->assertForbidden();
    }
    public function test_approved_dispute_reuses_return_workflow_and_closes_only_after_refund_reconciliation(): void
    {
        $item = $this->purchase(); $this->actor('BUYER');
        $id = $this->postJson('/api/buyer/disputes', ['kind' => 'B2C', 'order_id' => $item->order_id, 'listing_id' => $item->listing_id, 'reason' => 'OTHER', 'title' => 'Device needs return inspection', 'description' => 'Please review this device and arrange the verified return process.'])->assertCreated()->json('data.dispute_id');
        $this->actor('ADMIN'); $this->postJson('/api/admin/disputes/'.$id.'/resolve', ['resolution' => 'RETURN_REFUND', 'note' => 'Approved a full return after examining the submitted details.'])->assertOk()->assertJsonPath('data.status', 'IN_REVIEW');
        $case = Dispute::findOrFail($id); $return = \App\Models\OrderReturn::findOrFail($case->order_return_id); $tracking = $return->tracking_code; $this->assertNotEmpty($tracking);
        $this->postJson('/api/admin/disputes/'.$id.'/resolve', ['resolution' => 'WALLET_CREDIT', 'amount' => 100000, 'note' => 'Cannot issue compensation while return is pending.'])->assertUnprocessable();
        $this->actor('BUYER'); $this->postJson('/api/buyer/returns/'.$return->return_id.'/shipment', ['pickup_method' => 'DROP_OFF', 'contact_name' => 'Buyer', 'contact_phone' => '0901234567','external_carrier'=>'Test carrier','external_tracking'=>'TEST-RETURN-001'])->assertOk()->assertJsonPath('data.tracking_code', $tracking);
        $this->actor('ADMIN');
        foreach (['IN_TRANSIT', 'RECEIVED'] as $status) $this->postJson('/api/admin/returns/'.$return->return_id.'/status', ['status' => $status, 'note' => 'Verified stage and reconciled the physical handover.', 'refund_reference' => $status === 'REFUNDED' ? 'BANK-REFUND-TEST' : null])->assertOk();
        $this->postJson('/api/admin/returns/'.$return->return_id.'/inspection',['serial_reference'=>'SERIAL-TEST','accessories'=>'All accessories','condition'=>'Device matches evidence','result'=>'PASS','note'=>'Verified against original purchase.','confirmed'=>true])->assertOk();
        $this->completeCustomerRefund('return',$return->return_id,'BANK-REFUND-TEST')->assertOk();
        $this->assertDatabaseHas('disputes', ['dispute_id' => $id, 'status' => 'RESOLVED', 'active_key' => null]);
        $this->assertDatabaseCount('order_returns', 1);
    }
    public function test_inspection_assignment_proof_and_invited_third_party_are_authorized(): void
    {
        $trade = $this->trade(false); $trade->update(['status' => 'SUBMITTED', 'logistics_status' => 'PICKUP_SCHEDULED']); $this->actor('BUYER');
        $this->getJson('/api/inspection-chat/'.$trade->request_id)->assertOk()->assertJsonPath('data.room.writable', false)->assertJsonPath('data.room.inspector', null)->assertJsonPath('data.room.logistics_status', 'PICKUP_SCHEDULED')->assertJsonPath('data.room.state_message', 'Hồ sơ đang chờ giao nhận máy. Sau khi kho nhận máy và phân công kỹ thuật viên, bạn có thể nhắn tại đây.');
        $this->postJson('/api/inspection-chat/'.$trade->request_id.'/messages', ['client_id' => (string) Str::uuid(), 'body' => 'Chat cannot start before an inspector is assigned.'])->assertUnprocessable();
        $this->actor('ADMIN');
        $inspector = User::where('email', 'inspector@reloop.vn')->firstOrFail();
        $this->postJson('/api/operations/trade-in/'.$trade->request_id.'/start-inspection', ['inspector_id' => $inspector->user_id])->assertUnprocessable();
        $trade->update(['status' => 'RECEIVED', 'logistics_status' => 'WAREHOUSE_RECEIVED']);
        $this->postJson('/api/operations/trade-in/'.$trade->request_id.'/start-inspection', ['inspector_id' => $inspector->user_id])->assertCreated();
        $this->actor('BUYER'); $this->getJson('/api/inspection-chat/'.$trade->request_id)->assertOk()->assertJsonPath('data.room.writable', true)->assertJsonPath('data.room.inspector.user_id', $inspector->user_id);
        $this->actor('ADMIN');
        $this->postJson('/api/operations/trade-in/'.$trade->request_id.'/start-inspection', ['inspector_id' => $inspector->user_id])->assertUnprocessable();
        $this->actor('INSPECTOR');
        $proof = $this->postJson('/api/inspection-chat/'.$trade->request_id.'/evidence', ['note' => 'Original device component and packing proof', 'attachments' => [$this->photo()]])->assertCreated()->json('data.id');
        $id = $this->c2bCase($trade);
        $this->getJson('/api/disputes/'.$id)->assertOk()->assertJsonCount(0, 'data.inspection_evidence');
        $other = $this->outsider(); UserRole::create(['user_id' => $other->user_id, 'role_id' => Role::where('role_code', 'INSPECTOR')->first()->role_id]);
        Sanctum::actingAs($other, ['INSPECTOR']); $this->getJson('/api/disputes/'.$id)->assertForbidden();
        $this->getJson('/api/inspection-chat/'.$trade->request_id)->assertForbidden();
        $this->actor('ADMIN');
        $this->getJson('/api/disputes/'.$id)->assertOk()->assertJsonCount(1, 'data.inspection_evidence');
        foreach ([1, 2] as $repeat) $this->postJson('/api/admin/disputes/'.$id.'/participants', ['user_id' => $other->user_id])->assertOk();
        Sanctum::actingAs($other, ['INSPECTOR']); $this->getJson('/api/disputes/'.$id)->assertOk();
        $this->actor('ADMIN'); $this->postJson('/api/admin/disputes/'.$id.'/resolve', ['resolution' => 'REJECT', 'note' => 'Original inspection proof verifies the device condition.', 'inspection_media_ids' => [$proof]])->assertOk();
        $this->actor('BUYER'); $this->getJson('/api/disputes/'.$id)->assertOk()->assertJsonCount(1, 'data.messages.1.attachments');
    }
}
