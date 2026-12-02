<?php

namespace Tests\Feature;

use App\Models\{CatalogImport, CatalogImportRow, CatalogSourceOffer, DevicePassport, DeviceUnit, Listing, User};
use App\Services\{CatalogCsvNormalizer, CatalogImportService};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(InitMasterDataSeeder::class);
        Storage::fake('local');
    }

    private function admin(): User
    {
        $user = User::where('email','admin@reloop.vn')->firstOrFail();
        Sanctum::actingAs($user);
        return $user;
    }

    private function row(array $overrides=[]): array
    {
        return array_replace(array_fill_keys(CatalogCsvNormalizer::HEADERS,''),[
            'source_site'=>'CellphoneS','source_product_id'=>'nokia-demo','source_variant_id'=>'123',
            'source_url'=>'https://cellphones.com.vn/nokia-demo.html','crawled_at'=>'2026-11-01T12:00:00+07:00',
            'title'=>'Nokia test 128MB - Cũ Đẹp','category'=>'Điện thoại','brand'=>'Nokia','model_name'=>'Test',
            'storage_gb'=>'0.125','condition_label_source'=>'Cũ Đẹp','price_vnd'=>'500000',
            'availability_source'=>'IN_STOCK','image_url'=>'https://cdn2.cellphones.com.vn/device.png',
            'gallery_urls_json'=>'["https://cdn2.cellphones.com.vn/device.png"]','specs_json'=>'{"Bộ nhớ trong":"128 MB"}',
            'product_dimensions_mm_json'=>'{}','data_origin'=>'CRAWLED','import_status'=>'STAGED',
        ],$overrides);
    }

    private function csv(array $rows): string
    {
        $f=fopen('php://temp','r+');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,CatalogCsvNormalizer::HEADERS,',','"','');
        foreach($rows as $row) fputcsv($f,array_values($row),',','"','');rewind($f);return stream_get_contents($f);
    }

    private function preview(array $rows): CatalogImport
    {
        return app(CatalogImportService::class)->preview($this->csv($rows),'products.csv',$this->admin()->user_id);
    }

    public function test_admin_only_and_upload_preview_never_creates_inventory(): void
    {
        $this->getJson('/api/admin/workspace/imports')->assertUnauthorized();
        Sanctum::actingAs(User::where('email','buyer@reloop.vn')->firstOrFail());
        $this->getJson('/api/admin/workspace/imports')->assertForbidden();
        $this->postJson('/api/admin/workspace/imports')->assertForbidden();
        $this->admin();
        $file=UploadedFile::fake()->createWithContent('test.csv',$this->csv([$this->row()]));
        $result=$this->post('/api/admin/workspace/imports',['file'=>$file],['Accept'=>'application/json'])->assertOk()->assertJsonPath('data.summary.ready',1);
        $id=$result->json('data.id');
        $this->getJson('/api/admin/workspace/imports/'.$id)->assertOk()->assertJsonPath('data.rows.total',1);
        $rowId=CatalogImportRow::first()->id;
        $this->getJson('/api/admin/workspace/import-rows/'.$rowId)->assertOk()->assertJsonPath('data.raw_data.storage_gb','0.125');
        $this->assertDatabaseCount('device_units',0);$this->assertDatabaseCount('catalog_source_offers',0);
        Storage::disk('local')->assertExists('catalog-imports/'.CatalogImport::first()->sha256.'.csv');
    }

    public function test_invalid_header_rows_urls_json_and_duplicate_keys_are_reported(): void
    {
        $this->admin();
        $file=UploadedFile::fake()->createWithContent('wrong.csv',"Name,Price\r\nTest,42");
        $this->post('/api/admin/workspace/imports',['file'=>$file],['Accept'=>'application/json'])->assertUnprocessable();
        $batch=$this->preview([$this->row(['source_product_id'=>'invalid','source_variant_id'=>'999','price_vnd'=>'0','image_url'=>'javascript:alert(1)','specs_json'=>'[]']),$this->row(),$this->row()]);
        $this->assertSame(2,$batch->summary['invalid']);$this->assertSame(1,$batch->summary['ready']);
        $this->assertDatabaseCount('listings',0);
        $this->getJson('/api/admin/workspace/imports/'.$batch->id.'?status=INVALID')->assertOk()->assertJsonPath('data.rows.total',2);
    }

    public function test_confirmation_hash_and_commit_idempotency_preserve_decimal_null_and_raw(): void
    {
        $legacySpecs = \App\Models\Specification::count();
        $batch=$this->preview([$this->row()]);
        $path='/api/admin/workspace/imports/'.$batch->id.'/commit';
        $this->postJson($path,['sha256'=>str_repeat('0',64),'confirm'=>true])->assertUnprocessable();
        $this->postJson($path,['sha256'=>$batch->sha256,'confirm'=>false])->assertUnprocessable();
        $this->postJson($path,['sha256'=>$batch->sha256,'confirm'=>true])->assertOk()->assertJsonPath('data.summary.created',1);
        $this->postJson($path,['sha256'=>$batch->sha256,'confirm'=>true])->assertOk();
        $offer=CatalogSourceOffer::firstOrFail();$this->assertSame('0.1250',$offer->storage_gb);$this->assertNull($offer->ram_gb);
        $this->assertSame('0.125',CatalogImportRow::first()->raw_data['storage_gb']);
        $this->assertDatabaseCount('catalog_source_offers',1);$this->assertDatabaseCount('specifications',$legacySpecs);$this->assertDatabaseCount('device_units',0);
        $again=app(CatalogImportService::class)->preview($this->csv([$this->row()]),'same.csv',User::first()->user_id);
        $this->assertSame($batch->id,$again->id);
    }

    public function test_demo_skips_out_of_stock_and_review_and_has_no_fake_inspection_or_imei(): void
    {
        $batch=$this->preview([$this->row(),$this->row(['source_product_id'=>'out','source_variant_id'=>'124','availability_source'=>'OUT_OF_STOCK']),
            $this->row(['source_product_id'=>'mixed','source_variant_id'=>'125','category'=>'Laptop','title'=>'Zenbook ROG Cũ Đẹp','storage_gb'=>''])]);
        $service=app(CatalogImportService::class);$service->commit($batch->id,$batch->sha256);
        $path='/api/admin/workspace/imports/'.$batch->id.'/demos';
        $this->postJson($path,['confirm'=>true])->assertOk()->assertJsonPath('data.created',1);
        $this->postJson($path,['confirm'=>true])->assertOk()->assertJsonPath('data.created',0);
        $listing=Listing::firstOrFail();$snapshot=$listing->passportVersion->snapshot_data;
        $this->assertSame('GRADE_A',$listing->grade_code);$this->assertTrue($snapshot['is_demo']);$this->assertSame(0.125,$snapshot['specs']['storage_gb']);
        $this->assertDatabaseHas('device_passports',['status'=>'DRAFT']);$this->assertDatabaseCount('device_identifiers',0);
        $this->assertNull($snapshot['checklist'][0]['pass_status']);
        $this->getJson('/api/catalog/listings/'.$listing->listing_id)->assertOk()->assertJsonPath('data.is_demo',true)->assertJsonPath('data.grade_code','GRADE_A')->assertJsonPath('data.specs.storage_gb',0.125);
    }

    public function test_reimport_updates_offer_without_resetting_sold_listing_or_frozen_snapshot(): void
    {
        $batch=$this->preview([$this->row()]);$service=app(CatalogImportService::class);$service->commit($batch->id,$batch->sha256);$service->demos($batch->id,null,User::where('email','admin@reloop.vn')->first()->user_id);
        $listing=Listing::firstOrFail();$listing->update(['status'=>'SOLD']);$snapshot=$listing->passportVersion->snapshot_data;
        $new=$this->preview([$this->row(['price_vnd'=>'450000','crawled_at'=>'2026-11-02T12:00:00+07:00'])]);
        $service->commit($new->id,$new->sha256);$service->demos($new->id,null,User::where('email','admin@reloop.vn')->first()->user_id);
        $this->assertSame('450000',CatalogSourceOffer::first()->payload['price_vnd']);$this->assertDatabaseCount('listings',1);
        $this->assertSame('SOLD',$listing->fresh()->status);$this->assertSame('500000',$listing->fresh()->price);$this->assertSame($snapshot,$listing->passportVersion->fresh()->snapshot_data);
        // Older observations cannot overwrite a newer source quote.
        $older=$this->preview([$this->row(['price_vnd'=>'400000','crawled_at'=>'2026-10-01T12:00:00+07:00'])]);$service->commit($older->id,$older->sha256);
        $this->assertSame('450000',CatalogSourceOffer::first()->payload['price_vnd']);
    }

    public function test_description_filter_preserves_raw_but_removes_cross_sell_and_condition_conflicts(): void
    {
        $description="Màn hình OLED.\nTrong trường hợp cần thêm dung lượng, hãy cân nhắc phiên bản 256GB.\nCamera của iPhone cũ đẹp.\nDưới đây giá tham khảo tháng này:";
        $batch=$this->preview([$this->row(['condition_label_source'=>'Cũ Xước Cấn','description_text'=>$description])]);
        $row=$batch->rows()->first();$this->assertSame($description,$row->raw_data['description_text']);$this->assertSame('Màn hình OLED.',$row->normalized_data['description_text']);
    }

    public function test_real_v2_dataset_can_be_staged_without_corrupting_any_source_column(): void
    {
        $file=base_path('v2/products-reloop-500-v2.csv');
        $actor=$this->admin();$service=app(CatalogImportService::class);$batch=$service->preview(file_get_contents($file),'products-reloop-500-v2.csv',$actor->user_id);
        $this->assertSame(500,$batch->summary['total']);$this->assertSame(498,$batch->summary['ready']);$this->assertSame(2,$batch->summary['review']);$this->assertSame(0,$batch->summary['invalid']);
        $service->commit($batch->id,$batch->sha256);$this->assertDatabaseCount('catalog_source_offers',500);
        $this->assertSame(9,CatalogSourceOffer::where('storage_gb','0.125')->count());
        foreach([176,477,485] as $number) {
            $row=$batch->rows()->where('row_number',$number)->first();$this->assertNotSame($row->raw_data['description_text'],$row->normalized_data['description_text']);
        }
        $this->assertDatabaseCount('device_units',0);
        $this->getJson('/api/admin/workspace/source-offers?review=1')->assertOk()->assertJsonPath('data.total',2);
    }

    public function test_imported_demo_can_be_purchased_with_an_immutable_decimal_spec_snapshot(): void
    {
        $batch=$this->preview([$this->row()]);$service=app(CatalogImportService::class);$service->commit($batch->id,$batch->sha256);
        $service->demos($batch->id,null,User::where('email','admin@reloop.vn')->first()->user_id);$listing=Listing::firstOrFail();
        Sanctum::actingAs(User::where('email','buyer@reloop.vn')->firstOrFail());
        $this->postJson('/api/buyer/cart/add',['listing_id'=>$listing->listing_id])->assertSuccessful();
        $input=array_replace($this->checkoutDetails(),['listing_ids'=>[$listing->listing_id],'payment_method'=>'SANDBOX']);
        $response=$this->postJson('/api/buyer/checkout',$input)->assertCreated();
        $order=\App\Models\Order::findOrFail($response->json('data.order_id'));
        $this->assertSame(0.125,$order->items()->first()->specs_snapshot['storage_gb']);
        $this->assertSame('RESERVED',$listing->fresh()->status);
    }

    public function test_catalog_exposes_ordered_unique_gallery_and_single_image_fallback(): void
    {
        $batch=$this->preview([$this->row()]);$service=app(CatalogImportService::class);$service->commit($batch->id,$batch->sha256);
        $service->demos($batch->id,null,User::where('email','admin@reloop.vn')->first()->user_id);$listing=Listing::firstOrFail();
        $primary=$listing->image_url;$second='https://cdn2.cellphones.com.vn/device-back.png';
        $this->getJson('/api/catalog/listings/'.$listing->listing_id)->assertOk()->assertJsonPath('data.gallery_urls',[$primary]);
        $version=$listing->passportVersion;$snapshot=$version->snapshot_data;
        $snapshot['gallery_urls']=[$primary,$second,$second,'javascript:alert(1)','/api/private-evidence',null];
        $version->update(['snapshot_data'=>$snapshot]);
        $this->getJson('/api/catalog/listings/'.$listing->listing_id)->assertOk()->assertJsonPath('data.gallery_urls',[$primary,$second]);
        $this->getJson('/api/catalog/listings')->assertOk()->assertJsonPath('data.0.gallery_urls',[$primary,$second]);
    }
}
