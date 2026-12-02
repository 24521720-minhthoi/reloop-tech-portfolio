<?php
namespace Tests\Feature;

use App\Mail\OrderUpdateMail;
use App\Models\{DevicePassport, DeviceUnit, Listing, Order, PassportVersion, ProductModel, Reservation, User};
use App\Services\{CheckoutService, VietQrPayload};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckoutWorkflowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(InitMasterDataSeeder::class); Mail::fake(); Sanctum::actingAs(User::where('email', 'buyer@reloop.vn')->firstOrFail()); }
    private function listing(): Listing
    {
        $device = DeviceUnit::create(['model_id' => ProductModel::firstOrFail()->model_id, 'ownership_status' => 'COMPANY', 'physical_status' => 'AVAILABLE']);
        $passport = DevicePassport::create(['device_unit_id' => $device->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
        $version = PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A']]);
        return Listing::create(['device_unit_id' => $device->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'iPhone kiểm thử checkout', 'price' => 8900000, 'status' => 'ACTIVE']);
    }
    private function input(Listing $listing, string $method = 'SANDBOX'): array { return array_replace($this->checkoutDetails(), ['listing_ids' => [$listing->listing_id], 'payment_method' => $method]); }
    public function test_required_contact_and_delivery_fields_block_incomplete_orders(): void
    {
        $listing = $this->listing();
        $this->postJson('/api/buyer/checkout', ['listing_ids' => [$listing->listing_id]])->assertUnprocessable()->assertJsonValidationErrors(['shipping_address.name', 'contact_email', 'payment_method']);
        $data = $this->input($listing); $data['shipping_address']['phone'] = '123'; $data['contact_email'] = 'bad';
        $this->postJson('/api/buyer/checkout', $data)->assertUnprocessable();
        $this->assertDatabaseCount('orders', 0); $this->assertSame('ACTIVE', $listing->fresh()->status);
    }
    public function test_checkout_prices_server_side_saves_snapshot_and_retries_once(): void
    {
        $listing = $this->listing(); $data = $this->input($listing); $data['total_amount'] = 1; $data['shipping_fee'] = 0;
        $first = $this->postJson('/api/buyer/checkout', $data)->assertCreated()->assertJsonPath('data.total_amount', '8930000')->assertJsonPath('data.shipping_address.phone', '0901234567')->assertJsonPath('data.contact_email', 'checkout@example.invalid');
        $this->postJson('/api/buyer/checkout', $data)->assertCreated()->assertJsonPath('data.order_id', $first->json('data.order_id'));
        $this->assertDatabaseCount('orders', 1); Mail::assertSent(OrderUpdateMail::class, 1);
        $data['shipping_address']['address'] = '34 Đường khác'; $this->postJson('/api/buyer/checkout', $data)->assertConflict();
        $this->assertDatabaseCount('orders', 1);
    }
    public function test_qr_resumes_same_transaction_preserves_expiry_and_accepts_once(): void
    {
        $order = $this->postJson('/api/buyer/checkout', $this->input($this->listing()))->assertCreated()->json('data');
        $id = $order['order_id'];
        $pay = $this->postJson('/api/buyer/orders/'.$id.'/pay')->assertCreated()->assertJsonPath('data.is_sandbox', true)->json('data');
        $this->travel(3)->minutes();
        $this->postJson('/api/buyer/orders/'.$id.'/pay')->assertCreated()->assertJsonPath('data.transaction_id', $pay['transaction_id'])->assertJsonPath('data.expires_at', $pay['expires_at']);
        $this->postJson('/api/buyer/orders/'.$id.'/sandbox-payment', ['transaction_id' => $pay['transaction_id']])->assertOk()->assertJsonPath('data.order_status', 'PAID');
        $this->postJson('/api/buyer/orders/'.$id.'/sandbox-payment', ['transaction_id' => $pay['transaction_id']])->assertOk();
        Mail::assertSent(OrderUpdateMail::class, 2); $this->assertDatabaseCount('payment_transactions', 1);
        $this->getJson('/api/buyer/orders/'.$id)->assertOk()->assertJsonPath('data.status', 'PAID');
        $this->assertDatabaseHas('listings', ['listing_id' => $order['items'][0]['listing_id'], 'status' => 'SOLD']);
    }
    public function test_expired_order_cannot_resume_payment_and_releases_device(): void
    {
        $listing = $this->listing(); $order = $this->postJson('/api/buyer/checkout', $this->input($listing))->json('data');
        $pay = $this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->json('data');
        $this->travel(11)->minutes();
        $this->getJson('/api/buyer/orders/'.$order['order_id'])->assertOk()->assertJsonPath('data.status', 'EXPIRED');
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/sandbox-payment', ['transaction_id' => $pay['transaction_id']])->assertUnprocessable();
        $this->assertSame('ACTIVE', $listing->fresh()->status);
    }
    public function test_cod_has_no_payment_timeout_and_can_be_cancelled_without_refund(): void
    {
        $listing = $this->listing(); $order = $this->postJson('/api/buyer/checkout', $this->input($listing, 'COD'))->assertCreated()->assertJsonPath('data.status', 'CONFIRMED')->json('data');
        $this->travel(20)->minutes(); $this->getJson('/api/catalog/listings')->assertOk();
        $this->assertSame('RESERVED', $listing->fresh()->status);
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel', ['reason' => 'CHANGE_MIND', 'confirmed' => true])->assertSuccessful();
        $this->assertSame('ACTIVE', $listing->fresh()->status); $this->assertDatabaseHas('payments', ['order_id' => $order['order_id'], 'status' => 'CANCELLED']);
    }
    public function test_cod_requires_carrier_cash_collection_before_delivery_and_receipt(): void
    {
        $order = $this->postJson('/api/buyer/checkout', $this->input($this->listing(), 'COD'))->assertCreated()->json('data');
        Sanctum::actingAs(User::where('email', 'admin@reloop.vn')->firstOrFail());
        $url = '/api/admin/workspace/orders/'.$order['order_id'].'/fulfillment';
        $this->postJson($url, ['status' => 'SHIPPED', 'note' => 'Đã kiểm tra và bàn giao máy', 'carrier' => 'Test', 'tracking_code' => 'TEST-COD', 'recipient_name' => 'Khách test', 'recipient_phone' => '0901234567', 'delivery_address' => '12 Đường kiểm thử'])->assertOk();
        $this->postJson($url, ['status' => 'DELIVERED', 'note' => 'Xác minh khách đã nhận hàng'])->assertUnprocessable();
        $this->postJson($url, ['status' => 'DELIVERED', 'note' => 'Xác minh khách đã nhận hàng', 'cod_collected' => true, 'cod_reference' => 'COD-RECON-123'])->assertOk();
        $this->assertDatabaseHas('orders', ['order_id' => $order['order_id'], 'status' => 'PAID']);
        $this->assertDatabaseHas('payments', ['order_id' => $order['order_id'], 'status' => 'PAID']); Mail::assertSent(OrderUpdateMail::class, 2);
    }
    public function test_orders_and_payments_are_private_and_sandbox_disabled_in_production(): void
    {
        $order = $this->postJson('/api/buyer/checkout', $this->input($this->listing()))->assertCreated()->json('data');
        $other = User::create(['full_name' => 'Other buyer', 'email' => 'other-checkout@example.invalid', 'password_hash' => bcrypt('testing-password'), 'status' => 'ACTIVE']);
        \App\Models\UserRole::create(['user_id' => $other->user_id, 'role_id' => \App\Models\Role::where('role_code', 'BUYER')->firstOrFail()->role_id]); Sanctum::actingAs($other);
        $this->getJson('/api/buyer/orders/'.$order['order_id'])->assertForbidden();
        $this->app['env'] = 'production';
        $this->assertFalse(CheckoutService::sandbox());
        $this->postJson('/api/payment/callback', ['order_id' => $order['order_id'], 'status' => 'SUCCESS'])->assertForbidden();
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/sandbox-payment', ['transaction_id' => (string) Str::uuid()])->assertNotFound();
    }
    public function test_mail_failure_does_not_rollback_order_or_report_sent(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP unavailable'));
        $this->postJson('/api/buyer/checkout', $this->input($this->listing()))->assertCreated()->assertJsonPath('data.email_status', 'FAILED');
        $this->assertDatabaseCount('orders', 1);
    }
    public function test_vietqr_payload_matches_official_documentation_crc_example(): void
    {
        $this->assertSame('00020101021238560010A0000007270126000697041501121133666688880208QRIBFTTA53037045405790005802VN62220818Ung Ho Quy Vac Xin63043ACF', VietQrPayload::make('970415', '113366668888', 79000, 'Ung Ho Quy Vac Xin'));
    }
    public function test_bank_payment_requires_configuration_and_admin_reconciliation(): void
    {
        $data = $this->input($this->listing(), 'BANKING');
        $this->postJson('/api/buyer/checkout', $data)->assertUnprocessable();
        config(['checkout.bank_bin' => '970415', 'checkout.bank_account' => '113366668888', 'checkout.bank_account_name' => 'DEMO STORE']);
        $order = $this->postJson('/api/buyer/checkout', $data)->assertCreated()->json('data');
        $pay = $this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertCreated()->assertJsonPath('data.bank.account', '113366668888')->assertJsonPath('data.is_sandbox', false)->json('data');
        $this->assertStringStartsWith('000201', $pay['qr_code']);
        $url = '/api/admin/orders/'.$order['order_id'].'/bank-payment';
        $this->postJson($url, ['bank_reference' => 'BANK-TEST-01', 'amount' => 8930000, 'confirmed' => true])->assertForbidden();
        Sanctum::actingAs(User::where('email', 'admin@reloop.vn')->firstOrFail());
        $this->postJson($url, ['bank_reference' => 'BANK-TEST-01', 'amount' => 1, 'confirmed' => true])->assertUnprocessable();
        $this->postJson($url, ['bank_reference' => 'BANK-TEST-01', 'amount' => 8930000, 'confirmed' => true])->assertOk()->assertJsonPath('data.order_status', 'PAID');
    }
    public function test_late_bank_transfer_is_recorded_for_refund_without_reviving_expired_order(): void
    {
        config(['checkout.bank_bin' => '970415', 'checkout.bank_account' => '113366668888', 'checkout.bank_account_name' => 'DEMO STORE']);
        $listing = $this->listing();
        $order = $this->postJson('/api/buyer/checkout', $this->input($listing, 'BANKING'))->assertCreated()->json('data');
        $pay = $this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertCreated()->json('data');
        $this->postJson('/api/payment/callback', ['transaction_code' => $pay['transaction_code'], 'status' => 'SUCCESS', 'amount' => 8930000])->assertForbidden();
        $this->travel(11)->minutes(); $this->getJson('/api/buyer/orders/'.$order['order_id'])->assertJsonPath('data.status', 'EXPIRED');
        Sanctum::actingAs(User::where('email', 'admin@reloop.vn')->firstOrFail());
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/bank-payment', ['bank_reference' => 'LATE-BANK-01', 'amount' => 8930000, 'confirmed' => true])->assertOk()->assertJsonPath('data.payment_status', 'REFUND_PENDING')->assertJsonPath('data.order_status', 'EXPIRED');
        $this->assertSame('ACTIVE', $listing->fresh()->status);
    }
    public function test_reward_voucher_applies_shipping_only_and_returns_on_cancellation_or_expiry():void
    {
        $buyer=User::where('email','buyer@reloop.vn')->firstOrFail();$service=app(\App\Services\LearningService::class);
        $attempt=$service->start($buyer);$attempt->update(['score'=>5,'submitted_at'=>now()]);config(['learning.prizes'=>[['kind'=>'SHIPPING','amount'=>5000,'weight'=>100,'label'=>'5k']]]);$reward=$service->spin($buyer,$attempt->id);
        $listing=$this->listing();$input=$this->input($listing);$input['reward_code']=$reward->code;
        $order=$this->postJson('/api/buyer/checkout',$input)->assertCreated()->assertJsonPath('data.total_amount','8925000')->assertJsonPath('data.shipping_discount',5000)->json('data');
        $this->postJson('/api/buyer/learning/rewards/'.$reward->id.'/redeem')->assertUnprocessable();
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();$this->assertSame('ISSUED',$reward->fresh()->status);
        $input['checkout_key']=(string)Str::uuid();$next=$this->postJson('/api/buyer/checkout',$input)->assertCreated()->json('data');
        $this->travel(11)->minutes();$this->getJson('/api/buyer/orders/'.$next['order_id'])->assertJsonPath('data.status','EXPIRED');$this->assertSame('ISSUED',$reward->fresh()->status);
        $this->assertSame(8900000,(int)\App\Models\OrderItem::where('order_id',$next['order_id'])->value('price_at_purchase'));
    }
}
