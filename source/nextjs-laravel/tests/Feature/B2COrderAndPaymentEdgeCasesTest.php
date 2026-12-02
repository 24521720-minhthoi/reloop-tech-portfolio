<?php

namespace Tests\Feature;

use App\Models\DeviceIdentifier;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\Order;
use App\Models\PassportVersion;
use App\Models\Payment;
use App\Models\PaymentCallback;
use App\Models\PaymentTransaction;
use App\Models\ProductModel;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class B2COrderAndPaymentEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
        config(['checkout.shipping.STANDARD.fee' => 0]);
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
     * Helper to create an inspected IN_STOCK device unit with Device Passport.
     */
    private function createInStockDevice(): DeviceUnit
    {
        $model = ProductModel::firstOrFail();

        $unit = DeviceUnit::create([
            'model_id' => $model->model_id,
            'ownership_status' => 'COMPANY',
            'physical_status' => 'IN_STOCK',
        ]);

        DeviceIdentifier::create([
            'device_unit_id' => $unit->device_unit_id,
            'serial_number' => 'SN-B2C-'.str_replace('-', '', substr($unit->device_unit_id, 0, 8)),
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
                'grade' => 'GRADE_A',
                'specs' => ['ram_gb' => 8, 'storage_gb' => 256],
            ],
        ]);

        return $unit;
    }

    public function test_admin_publishes_in_stock_device_unit_to_marketplace(): void
    {
        $adminToken = $this->authenticate('admin@reloop.vn');
        $unit = $this->createInStockDevice();

        $response = $this->withAuth($adminToken)
            ->postJson('/api/v1/admin/listings/publish', [
                'device_unit_id' => $unit->device_unit_id,
                'title' => 'iPhone 13 256GB Midnight (Certified Grade A)',
                'price' => 13500000,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Duyệt đăng bán máy lên sàn B2C thành công.',
                'data' => [
                    'device_unit_id' => $unit->device_unit_id,
                    'title' => 'iPhone 13 256GB Midnight (Certified Grade A)',
                    'status' => 'ACTIVE',
                ],
            ]);

        $this->assertEquals(13500000, (float) $response->json('data.price'));

        $this->assertDatabaseHas('listings', [
            'device_unit_id' => $unit->device_unit_id,
            'status' => 'ACTIVE',
            'price' => 13500000,
        ]);

        // DeviceUnit physical status updated to AVAILABLE
        $this->assertSame('AVAILABLE', $unit->fresh()->physical_status);

        // Buyer can see it in marketplace
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $marketplaceRes = $this->withAuth($buyerToken)
            ->getJson('/api/buyer/listings');

        $marketplaceRes->assertStatus(200);
        $this->assertTrue(collect($marketplaceRes->json('data'))->contains('listing_id', $response->json('data.listing_id')));
    }

    public function test_buyer_checkout_and_successful_payment_callback_completes_order(): void
    {
        $adminToken = $this->authenticate('admin@reloop.vn');
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $unit = $this->createInStockDevice();

        // 1. Admin publishes listing
        $publishRes = $this->withAuth($adminToken)
            ->postJson('/api/v1/admin/listings/publish', [
                'device_unit_id' => $unit->device_unit_id,
                'title' => 'iPhone 13 Tested',
                'price' => 12000000,
            ]);
        $listingId = $publishRes->json('data.listing_id');

        // 2. Buyer checkouts
        $checkoutRes = $this->withAuth($buyerToken)
            ->postJson('/api/buyer/checkout', [
                ...$this->checkoutDetails(), 'listing_ids' => [$listingId],
            ]);

        $checkoutRes->assertStatus(201);
        $orderId = $checkoutRes->json('data.order_id');

        $this->assertDatabaseHas('orders', [
            'order_id' => $orderId,
            'status' => 'PENDING_PAYMENT',
        ]);
        $this->assertDatabaseHas('listings', [
            'listing_id' => $listingId,
            'status' => 'RESERVED',
        ]);

        // 3. Buyer initiates payment
        $payRes = $this->withAuth($buyerToken)
            ->postJson("/api/v1/buyer/orders/{$orderId}/pay", [
                'provider' => 'SANDBOX',
            ]);

        $payRes->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Khởi tạo giao dịch thanh toán thành công.',
                'data' => [
                    'order_id' => $orderId,
                    'provider' => 'SANDBOX',
                ],
            ]);

        $txnCode = $payRes->json('data.transaction_code');
        $this->assertNotEmpty($txnCode);
        $this->assertNotEmpty($payRes->json('data.payment_url'));
        $this->assertNotEmpty($payRes->json('data.qr_code'));

        // 4. Payment Gateway Webhook Callback arrives
        $this->flushHeaders();
        $callbackRes = $this->postJson('/api/v1/payment/callback', [
            'transaction_code' => $txnCode,
            'status' => 'SUCCESS',
            'idempotency_key' => 'IDEMP-'.$txnCode,
            'amount' => 12000000,
        ]);

        $callbackRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'message' => 'Thanh toán đơn hàng thành công.',
                'data' => [
                    'order_id' => $orderId,
                    'order_status' => 'PAID',
                    'payment_status' => 'PAID',
                ],
            ]);

        // Verify Order status -> PAID
        $this->assertSame('PAID', Order::findOrFail($orderId)->status);

        // Verify Payment status -> PAID
        $payment = Payment::where('order_id', $orderId)->firstOrFail();
        $this->assertSame('PAID', $payment->status);

        // Verify PaymentTransaction status -> SUCCESS
        $txn = PaymentTransaction::where('transaction_code', $txnCode)->firstOrFail();
        $this->assertSame('SUCCESS', $txn->status);

        // Verify PaymentCallback status -> PROCESSED
        $this->assertDatabaseHas('payment_callbacks', [
            'transaction_id' => $txn->transaction_id,
            'idempotency_key' => 'IDEMP-'.$txnCode,
            'status' => 'PROCESSED',
        ]);

        // Verify Listing -> SOLD
        $this->assertSame('SOLD', Listing::findOrFail($listingId)->status);

        // Verify DeviceUnit -> SOLD & CUSTOMER
        $this->assertSame('SOLD', $unit->fresh()->physical_status);
        $this->assertSame('CUSTOMER', $unit->fresh()->ownership_status);

        // Verify Reservation -> COMPLETED
        $reservation = Reservation::where('listing_id', $listingId)->firstOrFail();
        $this->assertSame('COMPLETED', $reservation->status);
    }

    public function test_duplicate_payment_callback_is_idempotent(): void
    {
        $adminToken = $this->authenticate('admin@reloop.vn');
        $buyerToken = $this->authenticate('buyer@reloop.vn');
        $unit = $this->createInStockDevice();

        $publishRes = $this->withAuth($adminToken)
            ->postJson('/api/v1/admin/listings/publish', [
                'device_unit_id' => $unit->device_unit_id,
                'price' => 10000000,
            ]);
        $listingId = $publishRes->json('data.listing_id');

        $checkoutRes = $this->withAuth($buyerToken)
            ->postJson('/api/buyer/checkout', [
                ...$this->checkoutDetails(), 'listing_ids' => [$listingId],
            ]);
        $orderId = $checkoutRes->json('data.order_id');

        $payRes = $this->withAuth($buyerToken)
            ->postJson("/api/v1/buyer/orders/{$orderId}/pay", ['provider' => 'VNPAY']);
        $txnCode = $payRes->json('data.transaction_code');

        $idempotencyKey = 'IDEMP-DUPLICATE-KEY-001';

        // 1st Callback: Initial processing
        $firstCallback = $this->postJson('/api/v1/payment/callback', [
            'transaction_code' => $txnCode,
            'status' => 'SUCCESS',
            'idempotency_key' => $idempotencyKey,
            'amount' => 10000000,
        ]);
        $firstCallback->assertStatus(200);

        $orderCountBefore = Order::count();
        $txnCountBefore = PaymentTransaction::count();
        $callbackCountBefore = PaymentCallback::count();

        // 2nd Callback: Send duplicate webhook with the same idempotency key
        $secondCallback = $this->postJson('/api/v1/payment/callback', [
            'transaction_code' => $txnCode,
            'status' => 'SUCCESS',
            'idempotency_key' => $idempotencyKey,
            'amount' => 10000000,
        ]);

        $secondCallback->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'is_duplicate' => true,
                    'order_id' => $orderId,
                    'order_status' => 'PAID',
                ],
            ]);

        // Assert no duplicate records or state changes were made
        $this->assertSame($orderCountBefore, Order::count());
        $this->assertSame($txnCountBefore, PaymentTransaction::count());
        $this->assertSame($callbackCountBefore, PaymentCallback::count());
        $this->assertSame('PAID', Order::findOrFail($orderId)->status);
        $this->assertSame('SOLD', Listing::findOrFail($listingId)->status);
    }

    public function test_late_payment_callback_after_expiry_triggers_refund_pending(): void
    {
        $adminToken = $this->authenticate('admin@reloop.vn');
        $firstBuyerToken = $this->authenticate('buyer@reloop.vn');
        $secondBuyer = User::create([
            'full_name' => 'Second Buyer',
            'email' => 'second.buyer@reloop.vn',
            'password_hash' => bcrypt('password'),
            'status' => 'ACTIVE',
        ]);
        $buyerRole = Role::where('role_code', 'BUYER')->firstOrFail();
        UserRole::create([
            'user_id' => $secondBuyer->user_id,
            'role_id' => $buyerRole->role_id,
        ]);
        $secondBuyerToken = $this->authenticate('second.buyer@reloop.vn', 'password');

        $unit = $this->createInStockDevice();

        $publishRes = $this->withAuth($adminToken)
            ->postJson('/api/v1/admin/listings/publish', [
                'device_unit_id' => $unit->device_unit_id,
                'price' => 11000000,
            ]);
        $listingId = $publishRes->json('data.listing_id');

        // 1. First buyer checkouts and initiates payment
        $checkoutRes = $this->withAuth($firstBuyerToken)
            ->postJson('/api/buyer/checkout', [...$this->checkoutDetails(), 'listing_ids' => [$listingId]]);
        $checkoutRes->assertStatus(201);
        $firstOrderId = $checkoutRes->json('data.order_id');

        $payRes = $this->withAuth($firstBuyerToken)
            ->postJson("/api/v1/buyer/orders/{$firstOrderId}/pay", ['provider' => 'SANDBOX']);
        $payRes->assertStatus(201);
        $firstTxnCode = $payRes->json('data.transaction_code');

        // 2. Ten minutes pass: Hold expires
        $this->travel(11)->minutes();

        // 3. Second buyer arrives, reserves and buys the released listing
        $secondCheckoutRes = $this->withAuth($secondBuyerToken)
            ->postJson('/api/buyer/checkout', [...$this->checkoutDetails(), 'listing_ids' => [$listingId]]);
        $secondCheckoutRes->assertStatus(201);
        $secondOrderId = $secondCheckoutRes->json('data.order_id');

        // Second buyer pays immediately on time
        $secondPayRes = $this->withAuth($secondBuyerToken)
            ->postJson("/api/v1/buyer/orders/{$secondOrderId}/pay", ['provider' => 'SANDBOX']);
        $secondTxnCode = $secondPayRes->json('data.transaction_code');

        $this->flushHeaders();
        $this->postJson('/api/v1/payment/callback', [
            'transaction_code' => $secondTxnCode,
            'status' => 'SUCCESS',
            'idempotency_key' => 'IDEMP-'.$secondTxnCode,
        ]);
        $this->assertSame('PAID', Order::findOrFail($secondOrderId)->status);
        $this->assertSame('SOLD', Listing::findOrFail($listingId)->status);

        // 4. Gateway sends LATE payment callback for First Buyer's expired order
        $this->flushHeaders();
        $lateCallbackRes = $this->postJson('/api/v1/payment/callback', [
            'transaction_code' => $firstTxnCode,
            'status' => 'SUCCESS',
            'idempotency_key' => 'IDEMP-LATE-'.$firstTxnCode,
            'amount' => 11000000,
        ]);

        $lateCallbackRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'action' => 'REFUND_PENDING',
                    'reason' => 'LATE_PAYMENT_DEVICE_RELEASED',
                    'order_id' => $firstOrderId,
                    'payment_status' => 'REFUND_PENDING',
                ],
            ]);

        // Assert First Buyer's order status remains EXPIRED (not overwritten to PAID)
        $this->assertSame('EXPIRED', Order::findOrFail($firstOrderId)->status);

        // Assert Payment & Transaction moved to REFUND_PENDING
        $firstPayment = Payment::where('order_id', $firstOrderId)->firstOrFail();
        $this->assertSame('REFUND_PENDING', $firstPayment->status);

        $firstTxn = PaymentTransaction::where('transaction_code', $firstTxnCode)->firstOrFail();
        $this->assertSame('REFUND_PENDING', $firstTxn->status);

        // Assert PaymentCallback records the refund pending incident
        $this->assertDatabaseHas('payment_callbacks', [
            'transaction_id' => $firstTxn->transaction_id,
            'status' => 'REFUND_PENDING',
        ]);

        // Assert the listing remains sold to the second buyer
        $this->assertSame('SOLD', Listing::findOrFail($listingId)->status);
    }
}
