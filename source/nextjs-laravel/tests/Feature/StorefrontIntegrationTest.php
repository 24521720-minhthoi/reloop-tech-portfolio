<?php

namespace Tests\Feature;

use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\PassportVersion;
use App\Models\ProductModel;
use App\Models\User;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorefrontIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
        config(['checkout.shipping.STANDARD.fee' => 0]);
    }

    private function listing(string $title, int $price): Listing
    {
        $device = DeviceUnit::create([
            'model_id' => ProductModel::firstOrFail()->model_id,
            'ownership_status' => 'COMPANY',
            'physical_status' => 'IN_STOCK',
        ]);
        $passport = DevicePassport::create([
            'device_unit_id' => $device->device_unit_id,
            'current_version' => 1,
            'status' => 'VERIFIED',
        ]);
        $version = PassportVersion::create([
            'passport_id' => $passport->passport_id,
            'version_number' => 1,
            'snapshot_data' => ['grade_code' => 'GRADE_A_PLUS', 'internal_note' => 'not-public'],
        ]);

        return Listing::create([
            'device_unit_id' => $device->device_unit_id,
            'passport_version_id' => $version->version_id,
            'title' => $title,
            'price' => $price,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_catalog_is_available_without_login_and_hides_unpublished_data(): void
    {
        $active = $this->listing('Thiết bị đang bán', 9000000);
        $sold = $this->listing('Thiết bị đã bán', 7000000);
        $sold->update(['status' => 'SOLD']);

        $this->getJson('/api/catalog/listings')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.listing_id', $active->listing_id)
            ->assertJsonMissing(['internal_note' => 'not-public']);
        $this->getJson('/api/catalog/listings/'.$active->listing_id)->assertOk()
            ->assertJsonPath('data.title', 'Thiết bị đang bán')
            ->assertJsonPath('data.grade_label_vn', 'Như mới')
            ->assertJsonMissingPath('data.passport_version')
            ->assertJsonMissingPath('data.device_unit_id');
        $this->getJson('/api/catalog/listings/'.$sold->listing_id)->assertNotFound();
        $this->getJson('/api/catalog/listings/iphone-mock-slug')->assertNotFound();
        $this->getJson('/api/catalog/models')->assertOk()
            ->assertJsonFragment(['model_name' => 'iPhone 13']);
    }

    public function test_selected_cart_items_create_a_persisted_order_with_backend_prices(): void
    {
        Sanctum::actingAs(User::where('email', 'buyer@reloop.vn')->firstOrFail(), ['BUYER']);
        $selected = $this->listing('Máy được chọn', 9000000);
        $remaining = $this->listing('Máy chưa chọn', 7000000);

        foreach ([$selected, $remaining] as $listing) {
            $this->postJson('/api/buyer/cart/add', ['listing_id' => $listing->listing_id])->assertOk();
        }
        $this->getJson('/api/buyer/cart')->assertOk()->assertJsonCount(2, 'data.items');
        $order = $this->postJson('/api/buyer/checkout', [
            ...$this->checkoutDetails(), 'listing_ids' => [$selected->listing_id],
            'total_amount' => 1,
        ])->assertCreated()->assertJsonPath('data.status', 'PENDING_PAYMENT');
        $orderId = $order->json('data.order_id');

        $this->assertDatabaseHas('orders', ['order_id' => $orderId, 'total_amount' => 9000000]);
        $this->assertDatabaseHas('order_items', ['order_id' => $orderId, 'listing_id' => $selected->listing_id]);
        $this->assertDatabaseHas('reservations', ['listing_id' => $selected->listing_id, 'status' => 'ACTIVE']);
        $this->getJson('/api/buyer/cart')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.listing_id', $remaining->listing_id);
        $this->getJson('/api/buyer/orders')->assertOk()->assertJsonPath('data.0.order_id', $orderId);
        $this->postJson('/api/buyer/cart/remove', ['listing_id' => $remaining->listing_id])->assertOk();
        $this->getJson('/api/buyer/cart')->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_cart_and_checkout_still_require_authentication(): void
    {
        $this->getJson('/api/buyer/cart')->assertUnauthorized();
        $this->postJson('/api/buyer/cart/add', [])->assertUnauthorized();
        $this->postJson('/api/buyer/checkout', [])->assertUnauthorized();
    }
}
