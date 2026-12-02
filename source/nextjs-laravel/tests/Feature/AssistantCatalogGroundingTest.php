<?php

namespace Tests\Feature;

use App\Models\{Brand,Category,DevicePassport,DeviceUnit,Listing,PassportVersion,ProductModel};
use App\Services\AssistantKnowledge;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantCatalogGroundingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp():void
    {
        parent::setUp();$this->seed(InitMasterDataSeeder::class);
        config(['assistant.provider'=>'openai','assistant.api_key'=>null,'assistant.fallback_provider'=>null,'assistant.groq_api_key'=>null]);Http::preventStrayRequests();
    }

    private function listing(string $brand,string $category,string $model,int $price,int $storage=128,string $status='ACTIVE',?string $title=null):Listing
    {
        $b=Brand::firstOrCreate(['name'=>$brand]);$c=Category::firstOrCreate(['name'=>$category]);
        $m=ProductModel::firstOrCreate(['brand_id'=>$b->brand_id,'category_id'=>$c->category_id,'model_name'=>$model]);
        $unit=DeviceUnit::create(['model_id'=>$m->model_id,'ownership_status'=>'COMPANY','physical_status'=>'AVAILABLE']);
        $passport=DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);
        $version=PassportVersion::create(['passport_id'=>$passport->passport_id,'version_number'=>1,'status'=>'ACTIVE','snapshot_data'=>['grade_code'=>'GRADE_A','specs'=>['storage_gb'=>$storage],'accessories'=>['Cáp USB']]]);
        return Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$version->version_id,'title'=>$title??$model.' '.$storage.'GB','price'=>$price,'status'=>$status]);
    }

    private function thread():array{return $this->postJson('/api/assistant/threads')->assertOk()->json('data');}
    private function ask(array $t,string $body,array $extra=[]):array
    {
        return $this->withHeader('X-Assistant-Token',$t['guest_token'])->postJson('/api/assistant/threads/'.$t['thread']['id'].'/messages',$extra+['body'=>$body,'client_key'=>(string)Str::uuid()])->assertOk()->json('data.messages');
    }

    public function test_samsung_question_uses_real_brand_and_does_not_default_to_phones():void
    {
        $tab=$this->listing('Samsung','Máy tính bảng','Galaxy Tab S7',6500000);
        $this->listing('Apple','Điện thoại','iPhone 13',8900000);
        $this->listing('Samsung','Điện thoại','Galaxy S23',6900000,256,'HIDDEN');
        config(['assistant.api_key'=>'configured-but-stock-must-not-call-ai']);
        $messages=$this->ask($this->thread(),'ở đây có bán samsung không');$reply=end($messages);
        $this->assertSame('CATALOG',$reply['payload']['mode']);
        $this->assertSame([$tab->listing_id],array_column($reply['payload']['products'],'id'));
        $this->assertStringContainsString('Samsung',$reply['body']);
        $this->assertStringNotContainsString('iPhone',$reply['body']);Http::assertNothingSent();
    }

    public function test_no_samsung_phone_or_unknown_brand_or_model_never_substitutes_apple():void
    {
        $this->listing('Samsung','Máy tính bảng','Galaxy Tab S7',6500000);
        $this->listing('Apple','Điện thoại','iPhone 13',8900000);
        foreach(['Có bán điện thoại Samsung không?','Có bán Xiaomi không?','Có Galaxy S24 không?','Ở đây có bán Oppo không?'] as $question){
            $result=app(AssistantKnowledge::class)->retrieve($question);
            $this->assertTrue($result['shop'],$question);$this->assertSame([],$result['products'],$question);
        }
    }

    public function test_aliases_category_and_model_filters_are_independent_of_listing_title():void
    {
        $s23=$this->listing('Samsung','Điện thoại','Galaxy S23',7900000,256,title:'Máy kiểm thử 256GB');
        $tab=$this->listing('Samsung','Máy tính bảng','Galaxy Tab S7',6500000);
        $this->listing('Apple','Điện thoại','iPhone 13',8900000,title:'Samsung compatible case bundle');
        foreach(['có bán sam sung không','Có bán Samsung không?'] as $q)$this->assertEqualsCanonicalizing([$s23->listing_id,$tab->listing_id],array_column(app(AssistantKnowledge::class)->retrieve($q)['products'],'id'));
        foreach(['Có Galaxy S23 không?','Tìm Samsung S23','galaxy s23 256gb'] as $q)$this->assertSame([$s23->listing_id],array_column(app(AssistantKnowledge::class)->retrieve($q)['products'],'id'),$q);
        $this->assertSame([$tab->listing_id],array_column(app(AssistantKnowledge::class)->retrieve('Có máy tính bảng Samsung không?')['products'],'id'));
    }

    public function test_budget_ranges_strict_bounds_storage_and_cheapest_use_actual_units():void
    {
        $low=$this->listing('Samsung','Điện thoại','Galaxy S23',5000000,128);
        $mid=$this->listing('Samsung','Điện thoại','Galaxy S23',7000000,256);
        $high=$this->listing('Samsung','Điện thoại','Galaxy S23',8000000,256);
        foreach([
            ['Samsung từ 6 đến 8 triệu',[$mid->listing_id,$high->listing_id]],
            ['Samsung dưới 8 triệu',[$low->listing_id,$mid->listing_id]],
            ['Samsung dưới 8.000.000 đồng',[$low->listing_id,$mid->listing_id]],
            ['Samsung trên 7 triệu',[$high->listing_id]],
            ['Samsung 256GB',[$mid->listing_id,$high->listing_id]],
            ['Samsung dưới 5 triệu',[]],
        ] as [$q,$ids])$this->assertEqualsCanonicalizing($ids,array_column(app(AssistantKnowledge::class)->retrieve($q)['products'],'id'),$q);
        $this->assertSame($low->listing_id,app(AssistantKnowledge::class)->retrieve('Samsung giá rẻ nhất')['products'][0]['id']);
    }

    public function test_followups_replace_brand_without_carrying_old_model_and_keep_budget():void
    {
        $this->listing('Apple','Điện thoại','iPhone 13',8900000,128);
        $s23=$this->listing('Samsung','Điện thoại','Galaxy S23',7900000,256);
        $this->listing('Samsung','Điện thoại','Galaxy S23 Ultra',12000000,256);
        $t=$this->thread();$this->ask($t,'Gợi ý iPhone 13 dưới 10 triệu');
        $messages=$this->ask($t,'còn Samsung?');$r=end($messages);
        $this->assertSame([$s23->listing_id],array_column($r['payload']['products'],'id'));
        $this->assertSame(10000000,$r['payload']['query_filters']['max']);
        $this->assertArrayNotHasKey('models',$r['payload']['query_filters']);
        $messages=$this->ask($t,'dưới 7 triệu');$r=end($messages);$this->assertSame([],$r['payload']['products']);$this->assertStringContainsString('Samsung',$r['body']);
    }

    public function test_explicit_new_search_overrides_product_page_and_old_brand():void
    {
        $iphone=$this->listing('Apple','Điện thoại','iPhone 13',8900000);
        $tab=$this->listing('Samsung','Máy tính bảng','Galaxy Tab S7',6500000);
        $r=app(AssistantKnowledge::class)->retrieve('Có bán Samsung không?',$iphone->listing_id);
        $this->assertNull($r['context_listing']);$this->assertSame([$tab->listing_id],array_column($r['products'],'id'));
        $r=app(AssistantKnowledge::class)->retrieve('Pin máy này thế nào?',$iphone->listing_id);
        $this->assertSame($iphone->listing_id,$r['context_listing']);
    }

    public function test_excluded_brands_and_android_never_offer_an_iphone():void
    {
        $this->listing('Apple','Điện thoại','iPhone 13',8900000);
        $s23=$this->listing('Samsung','Điện thoại','Galaxy S23',7900000);
        foreach(['Gợi ý điện thoại dưới 10 triệu không lấy Apple','Gợi ý Android dưới 10 triệu'] as $q)$this->assertSame([$s23->listing_id],array_column(app(AssistantKnowledge::class)->retrieve($q)['products'],'id'));
    }

    public function test_general_order_policy_does_not_force_login_and_private_status_still_does():void
    {
        $r=app(AssistantKnowledge::class)->retrieve('Hủy đơn hàng khác trả hàng như thế nào?');$this->assertSame('KNOWLEDGE',$r['intent']);$this->assertContains('policy-cancel-vs-return',array_column($r['sources'],'id'));
        foreach(['Kiểm tra đơn hàng của tôi','Đơn của tôi giao đến đâu?','Xem trạng thái đơn mua của mình'] as $q)$this->assertSame('ORDER',app(AssistantKnowledge::class)->retrieve($q)['intent'],$q);
    }

    public function test_expanded_knowledge_covers_real_store_questions_without_unrelated_products():void
    {
        $this->listing('Apple','Điện thoại','iPhone 13',8900000);
        foreach([
            ['Pin 99% có phải độ chai pin không?','policy-battery'],
            ['ReLoop bảo hành bao lâu?','policy-warranty'],
            ['Đăng ký bản tin email thế nào?','policy-newsletter'],
            ['Giỏ hàng thêm máy có giữ chỗ chưa?','policy-cart'],
            ['COD là gì?','policy-payment-methods'],
            ['Làm sao biết có kèm củ sạc không?','policy-accessories'],
        ] as [$q,$source]){$r=app(AssistantKnowledge::class)->retrieve($q);$this->assertContains($source,array_column($r['sources'],'id'),$q);$this->assertSame([],$r['products'],$q);}
    }

    public function test_stock_is_rechecked_after_listing_sells_and_count_is_not_capped_at_three():void
    {
        $items=[];for($i=0;$i<4;$i++)$items[]=$this->listing('Samsung','Điện thoại','Galaxy S23',7000000+$i);
        $r=app(AssistantKnowledge::class)->retrieve('Có bán Samsung không?');$this->assertSame(4,$r['matching_count']);$this->assertCount(3,$r['products']);
        foreach($items as $item)$item->update(['status'=>'SOLD']);
        $r=app(AssistantKnowledge::class)->retrieve('Có bán Samsung không?');$this->assertSame(0,$r['matching_count']);$this->assertSame([],$r['products']);
    }

    public function test_reserved_product_and_retail_discount_are_not_confused_with_available_stock_or_trade_quotes():void
    {
        $held=$this->listing('Samsung','Điện thoại','Galaxy S23',7000000,256,'RESERVED');
        $this->assertNotSame('VALUATION',app(AssistantKnowledge::class)->retrieve('Samsung có giảm giá không?')['intent']);
        $messages=$this->ask($this->thread(),'Máy này còn hàng không?',['listing_id'=>$held->listing_id]);$reply=end($messages);
        $this->assertStringContainsString('giữ chỗ',$reply['body']);$this->assertStringNotContainsString('đang bán phù hợp',$reply['body']);
        $this->assertSame('RESERVED',$reply['payload']['products'][0]['status']);
    }
}
