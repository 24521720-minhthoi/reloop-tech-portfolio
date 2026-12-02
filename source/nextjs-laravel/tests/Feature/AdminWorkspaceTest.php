<?php

namespace Tests\Feature;

use App\Models\{Acquisition, DevicePassport, DeviceUnit, Inspection, Listing, Order, OrderReturn, PassportVersion, Payout, ProductModel, Role, TradeInRequest, User, UserRole, Valuation};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
    }

    private function admin(): User
    {
        $user = User::where('email', 'admin@reloop.vn')->firstOrFail();
        Sanctum::actingAs($user, ['ADMIN']);
        return $user;
    }

    private function listing(): Listing
    {
        $device = DeviceUnit::create(['model_id' => ProductModel::firstOrFail()->model_id, 'ownership_status' => 'COMPANY', 'physical_status' => 'IN_STOCK']);
        $passport = DevicePassport::create(['device_unit_id' => $device->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
        $version = PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A_PLUS']]);
        return Listing::create(['device_unit_id' => $device->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'iPhone actual inventory', 'price' => 9000000, 'status' => 'ACTIVE']);
    }

    public function test_workspace_requires_admin_and_staff_cannot_purchase_even_with_buyer_role(): void
    {
        $paths = ['overview', 'orders', 'products', 'inventory', 'catalog', 'customers', 'settings', 'returns'];
        foreach ($paths as $path) $this->getJson('/api/admin/workspace/'.$path)->assertUnauthorized();
        foreach (['buyer@reloop.vn', 'inspector@reloop.vn'] as $email) {
            Sanctum::actingAs(User::where('email', $email)->firstOrFail());
            foreach ($paths as $path) $this->getJson('/api/admin/workspace/'.$path)->assertForbidden();
        }
        $admin = $this->admin();
        UserRole::create(['user_id' => $admin->user_id, 'role_id' => Role::where('role_code', 'BUYER')->first()->role_id]);
        $this->getJson('/api/buyer/cart')->assertForbidden();
        $this->postJson('/api/buyer/checkout', [])->assertForbidden();
        $this->postJson('/api/v1/trade-in/submit', [])->assertForbidden();
    }

    public function test_dashboard_uses_paid_orders_in_requested_period_and_lists_are_paginated(): void
    {
        $this->admin();
        $buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail();
        Order::create(['buyer_id' => $buyer->user_id, 'status' => 'PAID', 'total_amount' => 9000000]);
        Order::create(['buyer_id' => $buyer->user_id, 'status' => 'PENDING_PAYMENT', 'total_amount' => 5000000]);
        $old = Order::create(['buyer_id' => $buyer->user_id, 'status' => 'PAID', 'total_amount' => 12000000]);
        $old->forceFill(['created_at' => now()->subDays(15)])->save();
        $this->getJson('/api/admin/workspace/overview?days=7')->assertOk()->assertJsonPath('data.revenue', 9000000)->assertJsonPath('data.paid_orders', 1)->assertJsonCount(7, 'data.daily')->assertJsonPath('data.tasks.unfulfilled_orders', 2);
        $this->getJson('/api/admin/workspace/overview?days=30')->assertOk()->assertJsonPath('data.revenue', 21000000);
        $this->getJson('/api/admin/workspace/orders?per_page=1')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.total', 3)->assertJsonPath('data.last_page', 3);
        $this->getJson('/api/admin/workspace/orders?q=buyer%40reloop.vn&status=PAID')->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson('/api/admin/workspace/orders?per_page=1000')->assertUnprocessable();
    }

    public function test_product_edits_and_visibility_reach_catalog_but_reserved_products_are_protected(): void
    {
        $this->admin(); $listing = $this->listing();
        $data = ['title' => 'Updated actual device', 'price' => 8500000, 'description' => 'Actual accessories and condition', 'image_url' => 'https://example.com/device.jpg', 'status' => 'HIDDEN'];
        $this->patchJson('/api/admin/workspace/products/'.$listing->listing_id, $data)->assertOk();
        $this->getJson('/api/catalog/listings')->assertOk()->assertJsonCount(0, 'data');
        $data['status'] = 'ACTIVE';
        $this->patchJson('/api/admin/workspace/products/'.$listing->listing_id, $data)->assertOk();
        $this->getJson('/api/catalog/listings/'.$listing->listing_id)->assertOk()->assertJsonPath('data.price', '8500000')->assertJsonPath('data.description', $data['description'])->assertJsonPath('data.image_url', $data['image_url']);
        $listing->update(['status' => 'RESERVED']);
        $this->patchJson('/api/admin/workspace/products/'.$listing->listing_id, $data)->assertUnprocessable();
        $this->assertDatabaseHas('listings', ['listing_id' => $listing->listing_id, 'status' => 'RESERVED', 'price' => 8500000]);
        $data['image_url'] = 'javascript:alert(1)';
        $this->patchJson('/api/admin/workspace/products/'.$listing->listing_id, $data)->assertUnprocessable();
    }

    public function test_photo_upload_validates_file_and_inventory_can_publish_real_photo(): void
    {
        Storage::fake('public'); $this->admin();
        $this->postJson('/api/admin/workspace/photos', ['photo' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')])->assertUnprocessable();
        $image = UploadedFile::fake()->createWithContent('device.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $photo = $this->postJson('/api/admin/workspace/photos', ['photo' => $image])->assertCreated()->json('data.image_url');
        Storage::disk('public')->assertExists(substr($photo, strlen('/storage/')));
        $listing = $this->listing();
        $listing->delete();
        $this->postJson('/api/admin/listings/'.$listing->device_unit_id.'/publish', ['title' => 'Device with real photo', 'price' => 9500000, 'image_url' => $photo, 'description' => 'Documented device'])->assertCreated()->assertJsonPath('data.image_url', $photo);
        $this->getJson('/api/catalog/listings')->assertOk()->assertJsonPath('data.0.image_url', $photo);
        $this->getJson('/api/admin/workspace/inventory?status=AVAILABLE')->assertOk()->assertJsonPath('data.total', 1);
    }

    public function test_fulfillment_enforces_payment_sequence_and_preserves_purchase_snapshot(): void
    {
        $this->admin(); $buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail();
        $snapshot = [['product_name' => 'Frozen purchase snapshot', 'unit_price' => 9000000]];
        $order = Order::create(['buyer_id' => $buyer->user_id, 'status' => 'PENDING_PAYMENT', 'total_amount' => 9000000, 'snapshot_data' => $snapshot]);
        $path = '/api/admin/workspace/orders/'.$order->order_id.'/fulfillment';
        $shipment = ['status' => 'SHIPPED', 'carrier' => 'Test carrier', 'tracking_code' => 'TRACK-TEST-001', 'recipient_name' => 'Buyer', 'recipient_phone' => '0901234567', 'delivery_address' => 'Verified test address', 'note' => 'Handed over and checked receipt'];
        $this->postJson($path, $shipment)->assertUnprocessable();
        $order->update(['status' => 'PAID']);
        $this->postJson($path, ['status' => 'DELIVERED', 'note' => 'Delivery verified'])->assertUnprocessable();
        $this->postJson($path, $shipment)->assertOk()->assertJsonPath('data.status', 'SHIPPED')->assertJsonCount(1, 'data.events');
        $this->postJson($path, $shipment)->assertUnprocessable();
        $this->postJson($path, ['status' => 'DELIVERED', 'note' => 'Delivery verified'])->assertOk()->assertJsonPath('data.status', 'DELIVERED')->assertJsonCount(2, 'data.events');
        $this->assertSame($snapshot, $order->fresh()->snapshot_data);
        $this->assertSame('PAID', $order->fresh()->status);
        $this->getJson('/api/admin/workspace/orders/'.$order->order_id)->assertOk()->assertJsonPath('data.order.fulfillment.tracking_code', 'TRACK-TEST-001');
    }

    public function test_permissions_update_revokes_sessions_and_protects_current_admin(): void
    {
        $admin = $this->admin(); $buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail();
        $token = $buyer->createToken('old-session')->accessToken;
        $this->patchJson('/api/admin/workspace/customers/'.$buyer->user_id, ['status' => 'BLOCKED', 'roles' => ['BUYER']])->assertOk()->assertJsonPath('data.status', 'BLOCKED')->assertJsonMissingPath('data.password_hash');
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
        $this->patchJson('/api/admin/workspace/customers/'.$buyer->user_id, ['status' => 'ACTIVE', 'roles' => ['INSPECTOR']])->assertOk()->assertJsonPath('data.roles.0.role_code', 'INSPECTOR');
        $this->patchJson('/api/admin/workspace/customers/'.$admin->user_id, ['status' => 'BLOCKED', 'roles' => ['BUYER']])->assertUnprocessable();
        $this->assertDatabaseHas('users', ['user_id' => $admin->user_id, 'status' => 'ACTIVE']);
        $this->getJson('/api/admin/workspace/customers?role=ADMIN')->assertOk()->assertJsonPath('data.total', 1)->assertJsonMissingPath('data.data.0.password_hash');
    }

    public function test_return_queue_exposes_summary_without_private_paths_and_blocks_fulfillment(): void
    {
        $this->admin(); $listing = $this->listing(); $buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail();
        $order = Order::create(['buyer_id' => $buyer->user_id, 'status' => 'PAID', 'total_amount' => 9000000]);
        $case = OrderReturn::create(['user_id' => $buyer->user_id, 'order_id' => $order->order_id, 'listing_id' => $listing->listing_id, 'reason' => 'DAMAGED', 'description' => 'Documented damage reported by buyer', 'requested_resolution' => 'RETURN_REFUND', 'status' => 'REQUESTED', 'refund_amount' => 9000000, 'evidence_files' => [['path' => 'private-proof.png', 'name' => 'proof.png', 'mime' => 'image/png']]]);
        $this->getJson('/api/admin/workspace/returns?q=buyer%40reloop.vn&status=REQUESTED')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.customer.email', 'buyer@reloop.vn')->assertJsonPath('data.data.0.evidence_count', 1)->assertJsonMissing(['path' => 'private-proof.png']);
        $this->postJson('/api/admin/workspace/orders/'.$order->order_id.'/fulfillment', ['status' => 'SHIPPED', 'note' => 'Verified handover', 'carrier' => 'Test carrier', 'tracking_code' => 'TEST-001', 'recipient_name' => 'Buyer', 'recipient_phone' => '0901234567', 'delivery_address' => 'Verified test address'])->assertUnprocessable();
        $this->assertDatabaseMissing('order_fulfillments', ['order_id' => $order->order_id]);
    }

    public function test_payout_reconciliation_requires_reference_and_records_one_inventory_device(): void
    {
        $admin = $this->admin(); $buyer = User::where('email', 'buyer@reloop.vn')->firstOrFail();
        $trade = TradeInRequest::create(['user_id' => $buyer->user_id, 'model_id' => ProductModel::firstOrFail()->model_id, 'status' => 'ACCEPTED', 'declared_condition' => 'GOOD', 'preliminary_price' => 8000000]);
        $inspection = Inspection::create(['request_id' => $trade->request_id, 'inspector_id' => User::where('email', 'inspector@reloop.vn')->firstOrFail()->user_id, 'status' => 'COMPLETED']);
        $valuation = Valuation::create(['inspection_id' => $inspection->inspection_id, 'final_price' => 8000000, 'status' => 'ACCEPTED', 'expired_at' => now()->addDay()]);
        $acquisition = Acquisition::create(['valuation_id' => $valuation->valuation_id, 'status' => 'ACQUIRED', 'acquired_at' => now()]);
        $payout = Payout::create(['acquisition_id' => $acquisition->acquisition_id, 'amount' => 8000000, 'status' => 'PENDING']);
        app(\App\Services\TradeInPayoutService::class)->save($buyer,$trade->request_id,['expected_version'=>0,'bank_bin'=>'970436','account_number'=>'1234567890','account_name'=>'SELLER TEST']);
        $prepared=app(\App\Services\TradeInPayoutService::class)->prepare($admin,$payout->payout_id,['details_version'=>1,'amount'=>8000000]);
        $confirmation=['amount'=>8000000,'preparation_token'=>$prepared['preparation_token'],'recipient_confirmed'=>true,'transfer_confirmed'=>true];
        $path = '/api/admin/payouts/'.$payout->payout_id.'/reconcile';
        $this->postJson($path, ['serial_number' => 'ACTUAL-SERIAL-001'])->assertUnprocessable();
        $this->postJson($path, $confirmation+['serial_number' => 'ACTUAL-SERIAL-001', 'payment_reference' => 'BANK-TEST-001'])->assertOk()->assertJsonPath('data.payout.payment_reference', 'BANK-TEST-001');
        $this->assertDatabaseHas('payouts', ['payout_id' => $payout->payout_id, 'approved_by' => $admin->user_id, 'status' => 'PAID_OUT']);
        $this->assertDatabaseHas('device_identifiers', ['serial_number' => 'ACTUAL-SERIAL-001', 'imei' => null]);
        $this->postJson($path, ['serial_number' => 'OTHER-SERIAL', 'payment_reference' => 'BANK-TEST-002'])->assertUnprocessable();
        $this->assertDatabaseCount('device_units', 1);
    }

    public function test_store_settings_and_catalog_management_are_persistent(): void
    {
        $this->admin();
        $settings = ['store_name' => 'ReLoop Test', 'support_email' => 'help@example.test', 'support_phone' => '0901234567', 'drop_off_address' => 'Verified reception address', 'packing_instructions' => 'Pack and label the device.'];
        $this->putJson('/api/admin/workspace/settings', $settings)->assertOk();
        $this->getJson('/api/store/settings')->assertOk()->assertJsonPath('data.drop_off_address', $settings['drop_off_address']);
        $brand = $this->postJson('/api/admin/workspace/brands', ['name' => 'Test brand'])->assertCreated()->json('data.brand_id');
        $category = $this->postJson('/api/admin/workspace/categories', ['name' => 'Test category'])->assertCreated()->json('data.category_id');
        $this->postJson('/api/admin/product-models', ['brand_id' => $brand, 'category_id' => $category, 'model_name' => 'Test model'])->assertCreated();
        $this->getJson('/api/admin/workspace/catalog')->assertOk()->assertJsonFragment(['model_name' => 'Test model']);
    }
}
