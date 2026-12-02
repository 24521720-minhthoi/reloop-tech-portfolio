<?php

namespace Tests\Feature;

use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PassportVersion;
use App\Models\ProductModel;
use App\Models\User;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderReturnWorkflowTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Concerns\CompletesCustomerRefunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
        Storage::fake('local');
    }

    private function asUser(string $email = 'buyer@reloop.vn'): void
    {
        Sanctum::actingAs(User::where('email', $email)->firstOrFail());
    }

    private function order(string $status = 'DELIVERED'): array
    {
        $unit = DeviceUnit::create(['model_id' => ProductModel::firstOrFail()->model_id, 'ownership_status' => 'CUSTOMER', 'physical_status' => 'SOLD']);
        $passport = DevicePassport::create(['device_unit_id' => $unit->device_unit_id, 'current_version' => 1, 'status' => 'VERIFIED']);
        $version = PassportVersion::create(['passport_id' => $passport->passport_id, 'version_number' => 1, 'snapshot_data' => ['grade_code' => 'GRADE_A']]);
        $listing = Listing::create(['device_unit_id' => $unit->device_unit_id, 'passport_version_id' => $version->version_id, 'title' => 'iPhone test return', 'price' => 8000000, 'status' => 'SOLD']);
        $order = Order::create(['buyer_id' => User::where('email', 'buyer@reloop.vn')->firstOrFail()->user_id, 'total_amount' => 9000000, 'status' => $status]);
        OrderItem::create(['order_id' => $order->order_id, 'listing_id' => $listing->listing_id, 'passport_version_id' => $version->version_id, 'price_at_purchase' => 9000000, 'unit_price' => 9000000, 'product_name' => 'iPhone test return']);

        if ($status !== 'PENDING_PAYMENT') \App\Models\Payment::create(['order_id'=>$order->order_id,'total_amount'=>9000000,'payment_method'=>'BANKING','status'=>'PAID']);
        return [$order, $listing];
    }

    private function evidence(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('condition.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    }

    private function createCase(string $resolution = 'RETURN_REFUND'): string
    {
        $this->asUser();
        [$order, $listing] = $this->order();
        $response = $this->post('/api/buyer/returns', [
            'order_id' => $order->order_id, 'listing_id' => $listing->listing_id, 'reason' => 'DAMAGED',
            'description' => 'Màn hình có vết nứt khi mở kiện hàng.', 'requested_resolution' => $resolution,
            'refund_amount' => 1, 'evidence_files' => [$this->evidence()],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.refund_amount', '9000000')->assertJsonMissingPath('data.evidence_files');

        return $response->json('data.return_id');
    }

    public function test_return_requires_review_shipping_receipt_and_refund_reference(): void
    {
        $id = $this->createCase();
        $this->asUser('admin@reloop.vn');
        $this->postJson("/api/admin/returns/{$id}/status", ['status' => 'REFUNDED', 'note' => 'Chưa nhận được hàng', 'refund_reference' => 'FAKE'])->assertUnprocessable();
        $this->postJson("/api/admin/returns/{$id}/review", ['decision' => 'APPROVE_RETURN', 'note' => 'Đã kiểm tra bằng chứng. Vui lòng gửi lại thiết bị.'])->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->asUser();
        $this->postJson("/api/buyer/returns/{$id}/shipment", ['pickup_method' => 'DOOR_TO_DOOR_PICKUP', 'pickup_address' => '12 Nguyễn Trãi, Hà Nội', 'contact_name' => 'Khách hàng', 'contact_phone' => '0901234567'])->assertOk()->assertJsonPath('data.status', 'AWAITING_SHIPMENT');
        $this->asUser('admin@reloop.vn');
        foreach (['IN_TRANSIT', 'RECEIVED'] as $status) {
            $this->postJson("/api/admin/returns/{$id}/status", ['status' => $status, 'note' => 'Cập nhật đã kiểm tra giao nhận.'])->assertOk()->assertJsonPath('data.status', $status);
        }
        $this->postJson("/api/admin/returns/{$id}/inspection", ['serial_reference'=>'SERIAL-TEST','accessories'=>'Đầy đủ phụ kiện','condition'=>'Máy đúng tình trạng','result'=>'PASS','note'=>'Đã đối chiếu máy thực tế.','confirmed'=>true])->assertOk();
        $this->postJson("/api/admin/returns/{$id}/status", ['status' => 'REFUNDED', 'note' => 'Đã thực hiện giao dịch hoàn tiền.'])->assertUnprocessable();
        $this->completeCustomerRefund('return',$id,'BANK-REFUND-123')->assertOk()->assertJsonPath('data.refund.status','COMPLETED');
        $this->assertDatabaseHas('order_returns', ['return_id' => $id, 'status' => 'REFUNDED', 'refund_reference' => 'BANK-REFUND-123', 'refund_amount' => 9000000]);
    }

    public function test_refund_only_skips_shipping_and_customer_cannot_review(): void
    {
        $id = $this->createCase('REFUND_ONLY');
        $this->postJson("/api/admin/returns/{$id}/review", ['decision' => 'REFUND_ONLY', 'note' => 'Khách hàng tự phê duyệt.'])->assertForbidden();
        $this->asUser('admin@reloop.vn');
        $this->postJson("/api/admin/returns/{$id}/review", ['decision' => 'REFUND_ONLY', 'note' => 'Không cần gửi lại thiết bị.'])->assertOk()->assertJsonPath('data.status', 'REFUND_PENDING');
        $this->asUser();
        $this->postJson("/api/buyer/returns/{$id}/shipment", ['pickup_method' => 'DROP_OFF', 'contact_name' => 'Khách', 'contact_phone' => '0901234567'])->assertUnprocessable();
    }

    public function test_evidence_and_return_details_are_private(): void
    {
        $id = $this->createCase();
        $this->get("/api/returns/{$id}/evidence/0")->assertOk();
        $this->asUser('inspector@reloop.vn');
        $this->getJson("/api/returns/{$id}")->assertNotFound();
        $this->getJson("/api/returns/{$id}/evidence/0")->assertNotFound();
        $this->asUser('admin@reloop.vn');
        $this->getJson('/api/admin/returns')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_unpaid_orders_duplicates_and_missing_evidence_are_rejected(): void
    {
        $this->asUser();
        [$order, $listing] = $this->order('PENDING_PAYMENT');
        $data = ['order_id' => $order->order_id, 'listing_id' => $listing->listing_id, 'reason' => 'DAMAGED', 'description' => 'Thiết bị bị hỏng màn hình.', 'requested_resolution' => 'RETURN_REFUND'];
        $this->postJson('/api/buyer/returns', $data)->assertUnprocessable();
        $data['evidence_files'] = [$this->evidence()];
        $this->post('/api/buyer/returns', $data, ['Accept' => 'application/json'])->assertUnprocessable();
        $order->update(['status' => 'DELIVERED']);
        $this->post('/api/buyer/returns', $data, ['Accept' => 'application/json'])->assertCreated();
        $data['evidence_files'] = [$this->evidence()];
        $this->post('/api/buyer/returns', $data, ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_customer_can_cancel_before_shipping(): void
    {
        $id = $this->createCase();
        $this->postJson("/api/buyer/returns/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->postJson("/api/buyer/returns/{$id}/cancel")->assertUnprocessable();
    }
}
