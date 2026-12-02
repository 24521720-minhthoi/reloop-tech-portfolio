<?php

namespace Tests\Feature;

use App\Models\{DevicePassport, DeviceUnit, GradingPolicy, Listing, OrderItem, PassportVersion, ProductModel, User};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CatalogPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();$this->seed(InitMasterDataSeeder::class);
    }

    private function listing(string $condition): Listing
    {
        $unit=DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id,'ownership_status'=>'COMPANY','physical_status'=>'IN_STOCK']);
        $passport=DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'DRAFT']);
        $version=PassportVersion::create(['passport_id'=>$passport->passport_id,'version_number'=>1,'status'=>'ACTIVE','snapshot_data'=>[
            'origin'=>'CRAWL_DEMO','is_demo'=>true,'grade_code'=>'UNKNOWN','condition_label_source'=>$condition,'verified_at'=>null,
            'checklist'=>[['component_name'=>'Kiểm định thiết bị','status'=>'UNKNOWN','note'=>'Mẫu demo từ catalog nguồn.']],
        ]]);
        return Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$version->version_id,'title'=>'Nokia 3210 4G · Demo','description'=>"MẪU DEMO — dùng thử quy trình mua hàng.\n\nMàn hình và cấu hình sản phẩm.",'price'=>990000,'status'=>'ACTIVE']);
    }

    public function test_source_conditions_have_consistent_grades_without_inventing_battery_or_inspection(): void
    {
        foreach(['Cũ Đẹp'=>'GRADE_A','Cũ Trầy Xước'=>'GRADE_B','Cũ Xước Cấn'=>'GRADE_C','Like New'=>'GRADE_A_PLUS'] as $condition=>$code) {
            $listing=$this->listing($condition);
            $response=$this->getJson('/api/catalog/listings/'.$listing->listing_id)->assertOk()->assertJsonPath('data.title','Nokia 3210 4G')->assertJsonPath('data.grade_code',$code)
                ->assertJsonPath('data.grade_label_vn',GradingPolicy::detailsFor($code)['grade_label_vn'])->assertJsonPath('data.description','Màn hình và cấu hình sản phẩm.')
                ->assertJsonPath('data.device_passport_tab.checklist.0.status','OBSERVED')->assertJsonPath('data.device_passport_tab.verified_at',null);
            foreach($response->json('data.device_passport_tab.checklist') as $item) $this->assertNull($item['pass_status']);
            $this->assertSame('UNKNOWN',$listing->passportVersion->fresh()->snapshot_data['grade_code']);
            $this->assertSame('DRAFT',$listing->deviceUnit->passport->status);
            $this->assertSame($code,$listing->passportVersion->grade_code);
        }
        $this->assertDatabaseCount('product_reviews',0);
    }

    public function test_grading_guide_inspector_and_listing_use_the_same_labels(): void
    {
        $grades=$this->getJson('/api/catalog/grading')->assertOk()->assertJsonCount(4,'data')->json('data');
        Sanctum::actingAs(User::where('email','inspector@reloop.vn')->firstOrFail());
        $policies=$this->getJson('/api/inspector/grading-policies')->assertOk()->json('data');
        foreach($grades as $grade) {
            $policy=collect($policies)->firstWhere('grade_code',$grade['code']);$this->assertNotNull($policy);
            $this->assertSame($grade['label'],$policy['grade_label_vn']);
        }
    }

    public function test_generic_used_condition_does_not_guess_a_specific_grade_or_rewrite_order_history(): void
    {
        $listing=$this->listing('Cũ');$this->assertSame('UNKNOWN',$listing->grade_code);$this->assertSame('Đã qua sử dụng',$listing->grade_label_vn);
        $item=new OrderItem(['product_name'=>'Nokia 3210 4G · Demo','grade'=>'UNKNOWN']);
        $this->assertSame('Nokia 3210 4G',$item->product_name);$this->assertSame('Nokia 3210 4G · Demo',$item->getAttributes()['product_name']);
    }
}
