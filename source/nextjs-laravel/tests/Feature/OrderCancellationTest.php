<?php
namespace Tests\Feature;

use App\Models\{DevicePassport, DeviceUnit, Listing, Order, OrderCancellation, OrderFulfillment, PassportVersion, Payment, PaymentCallback, ProductModel, Reservation, User};
use App\Repositories\Contracts\OrderRepositoryInterface;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderCancellationTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\CompletesCustomerRefunds;
    protected function setUp(): void { parent::setUp(); $this->seed(InitMasterDataSeeder::class); }
    private function actor(string $role = 'buyer'): User { $user = User::where('email', $role.'@reloop.vn')->firstOrFail(); Sanctum::actingAs($user); return $user; }
    private function order(bool $paid = false, bool $shipped = false): Order
    {
        $buyer = $this->actor();
        $unit = DeviceUnit::create(['model_id' => ProductModel::firstOrFail()->model_id, 'ownership_status' => 'COMPANY', 'physical_status' => 'AVAILABLE']);
        $passport = DevicePassport::create(['device_unit_id' => $unit->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
        $version = PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A']]);
        $listing = Listing::create(['device_unit_id' => $unit->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'Cancellation fixture', 'price' => 8900000, 'status' => 'ACTIVE']);
        $repo = app(OrderRepositoryInterface::class); $order = $repo->createOrder($buyer->user_id, [$listing->listing_id], 8900000);
        if ($paid) { $transaction = $repo->createPaymentTransaction($order->order_id); $repo->processPaymentCallback(['transaction_code' => $transaction['transaction_code'], 'status' => 'SUCCESS']); }
        if ($shipped) OrderFulfillment::create(['order_id' => $order->order_id, 'status' => 'SHIPPED', 'tracking_code' => 'TEST-SHIP', 'carrier' => 'Test carrier', 'events' => []]);
        return $order->fresh(['items', 'fulfillment', 'payments']);
    }
    private function cancel(Order $order) { return $this->postJson('/api/buyer/orders/'.$order->order_id.'/cancel', ['reason' => 'CHANGE_MIND', 'confirmed' => true]); }
    private function approve(Order $order, array $more = []) { $this->actor('admin'); return $this->postJson('/api/admin/orders/'.$order->order_id.'/cancellation/review', ['decision' => 'APPROVE', 'note' => 'Verified current order and warehouse status.', ...$more]); }
    private function refund(Order $order) { return $this->completeCustomerRefund('cancellation',$order->order_id,'BANK-'.$order->order_id); }

    public function test_unpaid_cancellation_is_immediate_idempotent_preserves_order_and_releases_its_reservation(): void
    {
        $order = $this->order(); $snapshot = $order->snapshot_data; $listing = $order->items->first()->listing;
        $this->getJson('/api/buyer/orders')->assertOk()->assertJsonPath('data.0.cancellation_mode', 'IMMEDIATE');
        $this->cancel($order)->assertOk()->assertJsonPath('data.status', 'APPROVED')->assertJsonPath('data.refund_status', 'NOT_REQUIRED');
        $this->cancel($order)->assertOk();
        $this->assertDatabaseCount('order_cancellations', 1); $this->assertSame('CANCELLED', $order->fresh()->status); $this->assertSame($snapshot, $order->fresh()->snapshot_data);
        $this->assertSame('ACTIVE', $listing->fresh()->status); $this->assertDatabaseHas('reservations', ['order_id' => $order->order_id, 'status' => 'CANCELLED']);
        $this->assertDatabaseHas('payments', ['order_id' => $order->order_id, 'status' => 'CANCELLED']);
        $this->postJson('/api/buyer/orders/'.$order->order_id.'/pay')->assertUnprocessable();
    }
    public function test_paid_order_requires_approval_then_exactly_one_full_refund_and_is_reported(): void
    {
        $order = $this->order(true); $listing = $order->items->first()->listing;
        $this->cancel($order)->assertOk()->assertJsonPath('data.status', 'REQUESTED');
        $this->assertSame('PAID', $order->fresh()->status); $this->assertSame('SOLD', $listing->fresh()->status);
        $this->approve($order)->assertOk()->assertJsonPath('data.refund_amount', '8900000')->assertJsonPath('data.refund_status', 'PENDING');
        $this->assertSame('CANCELLED', $order->fresh()->status); $this->assertSame('ACTIVE', $listing->fresh()->status);
        $this->assertSame('COMPANY', $listing->fresh()->deviceUnit->ownership_status);
        $this->refund($order)->assertOk()->assertJsonPath('data.refund.status', 'COMPLETED'); $this->refund($order)->assertUnprocessable();
        $this->assertDatabaseHas('payments', ['order_id' => $order->order_id, 'status' => 'REFUNDED']);
        $this->getJson('/api/admin/workspace/overview')->assertOk()->assertJsonPath('data.revenue', 8900000)->assertJsonPath('data.refunds', 8900000)->assertJsonPath('data.net_revenue', 0);
    }
    public function test_shipping_cancellation_needs_carrier_confirmation_and_warehouse_receipt_before_restock_or_refund(): void
    {
        $order = $this->order(true, true); $listing = $order->items->first()->listing;
        $this->cancel($order)->assertOk()->assertJsonPath('data.mode', 'CARRIER_REVIEW');
        $this->approve($order)->assertUnprocessable();
        $this->assertDatabaseHas('order_cancellations', ['order_id' => $order->order_id, 'status' => 'REQUESTED']);
        $this->approve($order, ['carrier_confirmed' => true, 'carrier_reference' => 'CARRIER-STOP-001'])->assertOk()->assertJsonPath('data.return_status', 'RETURNING');
        $this->assertSame('SOLD', $listing->fresh()->status); $this->refund($order)->assertUnprocessable();
        $this->postJson('/api/admin/orders/'.$order->order_id.'/cancellation/received', ['receipt_reference' => 'WAREHOUSE-001', 'note' => 'Serial checked and complete device received.', 'confirmed' => true])->assertOk()->assertJsonPath('data.return_status', 'RECEIVED');
        $this->assertSame('ACTIVE', $listing->fresh()->status); $this->refund($order)->assertOk();
    }
    public function test_rejected_request_does_not_cancel_order_and_cannot_be_requested_again(): void
    {
        $order = $this->order(true); $this->cancel($order)->assertOk(); $this->actor('admin');
        $this->postJson('/api/admin/orders/'.$order->order_id.'/cancellation/review', ['decision' => 'REJECT', 'note' => 'Verified request and explained the rejection.'])->assertOk()->assertJsonPath('data.status', 'REJECTED');
        $this->assertSame('PAID', $order->fresh()->status); $this->actor(); $this->cancel($order)->assertUnprocessable();
        $this->assertDatabaseCount('order_cancellations', 1);
    }
    public function test_order_ownership_roles_delivered_orders_and_reason_confirmation_are_enforced(): void
    {
        $order = $this->order(); $owner = $order->buyer_id;
        $stranger = User::create(['full_name' => 'Other buyer', 'email' => 'cancel-other@example.test', 'password_hash' => bcrypt('password'), 'status' => 'ACTIVE']);
        \App\Models\UserRole::create(['user_id' => $stranger->user_id, 'role_id' => \App\Models\Role::where('role_code', 'BUYER')->value('role_id')]); Sanctum::actingAs($stranger); $this->cancel($order)->assertForbidden();
        $this->actor('inspector'); $this->cancel($order)->assertForbidden();
        $this->actor(); $this->postJson('/api/buyer/orders/'.$order->order_id.'/cancel', ['reason' => 'OTHER', 'confirmed' => true])->assertUnprocessable();
        $this->postJson('/api/buyer/orders/'.$order->order_id.'/cancel', ['reason' => 'CHANGE_MIND', 'confirmed' => false])->assertUnprocessable();
        $order->update(['status' => 'COMPLETED']); $this->cancel($order)->assertUnprocessable(); $this->assertDatabaseCount('order_cancellations', 0);
    }
    public function test_expired_old_order_cannot_cancel_or_release_new_order_reservation_even_for_same_buyer(): void
    {
        $old = $this->order(); $listing = $old->items->first()->listing; $this->travel(11)->minutes();
        $repo = app(OrderRepositoryInterface::class); $new = $repo->createOrder($old->buyer_id, [$listing->listing_id], 8900000);
        $this->cancel($old)->assertUnprocessable();
        $this->assertSame('EXPIRED', $old->fresh()->status);
        $this->assertSame('RESERVED', $listing->fresh()->status); $this->assertDatabaseHas('reservations', ['order_id' => $new->order_id, 'status' => 'ACTIVE']);
        $this->assertSame('PENDING_PAYMENT', $new->fresh()->status);
    }
    public function test_successful_payment_arriving_after_cancellation_never_revives_order_or_takes_new_buyers_stock(): void
    {
        $order = $this->order(); $repo = app(OrderRepositoryInterface::class); $payment = $repo->createPaymentTransaction($order->order_id); $listing = $order->items->first()->listing;
        $this->cancel($order)->assertOk(); $newOrder = $repo->createOrder($order->buyer_id, [$listing->listing_id], 8900000);
        $result = $repo->processPaymentCallback(['transaction_code' => $payment['transaction_code'], 'status' => 'SUCCESS', 'idempotency_key' => 'LATE-ONE']);
        $this->assertSame('REFUND_PENDING', $result['action']); $this->assertSame('CANCELLED', $order->fresh()->status);
        $this->assertSame('RESERVED', $listing->fresh()->status); $this->assertDatabaseHas('reservations', ['order_id' => $newOrder->order_id, 'status' => 'ACTIVE']);
        $this->assertDatabaseHas('order_cancellations', ['order_id' => $order->order_id, 'refund_status' => 'PENDING', 'refund_amount' => 8900000]);
        $duplicate = $repo->processPaymentCallback(['transaction_code' => $payment['transaction_code'], 'status' => 'SUCCESS', 'idempotency_key' => 'LATE-TWO']);
        $this->assertTrue($duplicate['is_duplicate']); $this->assertDatabaseCount('payment_callbacks', 1);
        $this->refund($order)->assertOk(); $this->assertSame('RESERVED', $listing->fresh()->status);
    }
    public function test_pending_cancellation_blocks_fulfillment_and_parallel_return_workflow(): void
    {
        $order = $this->order(true); $this->cancel($order)->assertOk();
        $this->postJson('/api/buyer/returns', ['order_id' => $order->order_id, 'listing_id' => $order->items->first()->listing_id, 'reason' => 'OTHER', 'description' => 'Support case must not overlap active cancellation.', 'requested_resolution' => 'REFUND_ONLY'])->assertUnprocessable();
        $this->actor('admin'); $this->postJson('/api/admin/workspace/orders/'.$order->order_id.'/fulfillment', ['status' => 'SHIPPED', 'note' => 'Attempt to ship while cancellation is pending.', 'carrier' => 'Test', 'tracking_code' => 'SHIP-001', 'recipient_name' => 'Buyer', 'recipient_phone' => '0901234567', 'delivery_address' => 'Test address'])->assertUnprocessable();
        $this->getJson('/api/admin/workspace/orders?cancellation=REQUESTED')->assertOk()->assertJsonPath('data.total', 1);
    }
}
