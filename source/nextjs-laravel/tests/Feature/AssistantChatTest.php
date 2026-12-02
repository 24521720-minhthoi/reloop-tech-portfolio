<?php
namespace Tests\Feature;
use App\Models\{AdviceMessage,AssistantMessage,AssistantThread,DevicePassport,DeviceUnit,ExpertArticle,Listing,Order,PassportVersion,ProductModel,User};
use App\Services\AssistantModel;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Event,Http};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AssistantChatTest extends TestCase {
    use RefreshDatabase;
    protected function setUp():void{parent::setUp();$this->seed(InitMasterDataSeeder::class);config(['assistant.provider'=>'openai','assistant.api_key'=>null,'assistant.fallback_provider'=>null,'assistant.groq_api_key'=>null]);Http::preventStrayRequests();}
    private function buyer():User {return User::where('email','buyer@reloop.vn')->firstOrFail();}
    private function thread():array{return $this->postJson('/api/assistant/threads',[])->assertOk()->json('data');}
    private function send(array $thread,string $body,array $extra=[]){return $this->withHeaders($thread['guest_token']?['X-Assistant-Token'=>$thread['guest_token']]:[])->postJson('/api/assistant/threads/'.$thread['thread']['id'].'/messages',$extra+['body'=>$body,'client_key'=>(string)Str::uuid()]);}
    private function listing(string $status='ACTIVE',int $price=8000000):Listing {$unit=DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id,'ownership_status'=>'COMPANY','physical_status'=>'AVAILABLE']);$passport=DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);$version=PassportVersion::create(['passport_id'=>$passport->passport_id,'version_number'=>1,'status'=>'ACTIVE','snapshot_data'=>['grade_code'=>'GRADE_A']]);return Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$version->version_id,'title'=>'iPhone 13 kiểm thử','price'=>$price,'status'=>$status]);}
    public function test_guest_token_is_required_and_only_hash_is_stored():void {
        $t=$this->thread();$id=$t['thread']['id'];$row=AssistantThread::findOrFail($id);$this->assertNotSame($t['guest_token'],$row->guest_hash);$this->assertSame(hash('sha256',$t['guest_token']),$row->guest_hash);$this->getJson('/api/assistant/threads/'.$id)->assertForbidden();$this->withHeader('X-Assistant-Token',$t['guest_token'])->getJson('/api/assistant/threads/'.$id)->assertOk()->assertJsonMissingPath('data.guest_hash');$row->update(['expires_at'=>now()->subSecond()]);$this->getJson('/api/assistant/threads/'.$id)->assertNotFound();
    }
    public function test_no_key_is_truthfully_search_and_repeat_message_is_idempotent():void {
        $t=$this->thread();$key=(string)Str::uuid();$first=$this->send($t,'Phí giao hàng tiêu chuẩn là bao nhiêu?',['client_key'=>$key])->assertOk()->assertJsonPath('data.messages.1.payload.mode','SEARCH');$this->send($t,'Phí giao hàng tiêu chuẩn là bao nhiêu?',['client_key'=>$key])->assertOk();$this->assertDatabaseCount('assistant_messages',2);$this->send($t,'Thay đổi câu hỏi dùng cùng mã',['client_key'=>$key])->assertConflict();Http::assertNothingSent();$this->getJson('/api/assistant/config')->assertJsonPath('data.ai_configured',false);
    }
    public function test_ai_uses_response_schema_only_known_sources_no_provider_storage_and_redacts_email():void {
        config(['assistant.api_key'=>'test-backend-key']);$captured=null;
        Http::fake(['https://api.openai.com/v1/responses'=>function($r)use(&$captured){$captured=$r->data();return Http::response(['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode(['answer'=>'Giao hàng tiêu chuẩn có phí 30.000 đồng.','source_ids'=>['policy-shipping'],'needs_human'=>false])]]]]]);}]);
        $response=$this->send($this->thread(),'Phí giao hàng tiêu chuẩn cho tôi, email private-person@example.invalid')->assertOk()->assertJsonPath('data.messages.1.payload.mode','AI');$this->assertFalse($captured['store']);$this->assertSame('json_schema',$captured['text']['format']['type']);$this->assertStringNotContainsString('private-person@example.invalid',$captured['input']);$this->assertStringNotContainsString('test-backend-key',$response->getContent());
    }
    public function test_gemini_uses_backend_key_and_structured_sources_and_handles_quota_or_blocked_output():void {
        config(['assistant.provider'=>'gemini','assistant.model'=>'gemini-3.5-flash-lite','assistant.api_key'=>'test-gemini-key']);
        $captured=null;$nextResponse=null;
        Http::fake(['https://generativelanguage.googleapis.com/*'=>function($r)use(&$captured,&$nextResponse){
            $captured=$r;
            if($nextResponse)return $nextResponse;
            $parts=[['thought'=>true,'text'=>'Internal reasoning must not be displayed'],['text'=>json_encode(['answer'=>'Giao hàng tiêu chuẩn có phí 30.000 đồng.','source_ids'=>['policy-shipping'],'needs_human'=>false])]];
            return Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>$parts]]]]);
        }]);
        $r=$this->send($this->thread(),'Phí giao hàng tiêu chuẩn, email private-person@example.invalid')->assertOk()->assertJsonPath('data.messages.1.payload.mode','AI');
        $this->assertTrue($captured->hasHeader('x-goog-api-key','test-gemini-key'));
        $this->assertStringEndsWith('/gemini-3.5-flash-lite:generateContent',$captured->url());
        $this->assertStringNotContainsString('test-gemini-key',$captured->url());
        $this->assertStringNotContainsString('private-person@example.invalid',$captured['contents'][0]['parts'][0]['text']);
        $this->assertSame('APPLICATION_JSON',$captured['generationConfig']['responseFormat']['text']['mimeType']);
        $this->assertStringNotContainsString('Internal reasoning',$r->getContent());
        foreach([Http::response([],429),Http::response(['candidates'=>[['finishReason'=>'SAFETY']]]),Http::response(['candidates'=>[['finishReason'=>'MAX_TOKENS']]])] as $response){$nextResponse=$response;$this->send($this->thread(),'Phí giao hàng tiêu chuẩn?')->assertOk()->assertJsonPath('data.messages.1.payload.mode','SEARCH');}
    }
    public function test_fabricated_citations_html_timeout_and_daily_cap_fall_back_safely():void {
        config(['assistant.api_key'=>'test-key']);Http::fake(['*'=>Http::response(['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['answer'=>'Miễn phí mọi đơn hàng','source_ids'=>['fake-policy'],'needs_human'=>false])]]]]])]);$this->send($this->thread(),'Phí giao hàng tiêu chuẩn?')->assertJsonPath('data.messages.1.payload.mode','SEARCH');
        Http::fake(['*'=>Http::response([],503)]);$this->send($this->thread(),'Phí giao hàng tiêu chuẩn?')->assertJsonPath('data.messages.1.payload.mode','SEARCH');
        config(['assistant.daily_calls'=>0]);Http::fake();$this->send($this->thread(),'Phí giao hàng tiêu chuẩn?')->assertOk()->assertJsonPath('data.messages.1.payload.mode','SEARCH');Http::assertNothingSent();
    }
    public function test_catalog_uses_real_stock_and_budget_and_hidden_listing_is_not_exposed():void {
        $visible=$this->listing();$this->listing('ACTIVE',15000000);$hidden=$this->listing('HIDDEN',5000000);$t=$this->thread();$data=$this->send($t,'Gợi ý điện thoại dưới 10 triệu')->assertOk()->json('data.messages.1.payload');$this->assertSame('CATALOG',$data['mode']);$this->assertCount(1,$data['products']);$this->assertSame($visible->listing_id,$data['products'][0]['id']);$this->send($t,'Pin máy này ra sao?',['listing_id'=>$hidden->listing_id])->assertNotFound();$this->send($t,'Gợi ý điện thoại dưới 2 triệu')->assertOk()->assertJsonCount(0,'data.messages.3.payload.products');Http::assertNothingSent();
    }
    public function test_only_published_knowledge_is_retrieved():void {
        ExpertArticle::create(['title'=>'Hướng dẫn zebraterm','slug'=>'zebraterm-private','category'=>'Máy','summary'=>'Bản nháp','body'=>'ZEBRATERM PRIVATE DRAFT CONTENT','sources'=>[],'published'=>false]);$r=$this->send($this->thread(),'Giải thích zebraterm giúp tôi')->assertOk();$this->assertStringNotContainsString('PRIVATE DRAFT',$r->getContent());$r->assertJsonCount(0,'data.messages.1.payload.sources');
    }
    public function test_private_orders_are_owned_and_never_sent_to_model():void {
        config(['assistant.api_key'=>'test-key']);Sanctum::actingAs($this->buyer());$order=Order::create(['buyer_id'=>$this->buyer()->user_id,'status'=>'CONFIRMED','total_amount'=>8900000,'shipping_address'=>['address'=>'Private home address'],'contact_email'=>'private-contact@example.invalid']);$other=Order::create(['buyer_id'=>User::where('email','admin@reloop.vn')->value('user_id'),'status'=>'CONFIRMED','total_amount'=>9900000]);$t=$this->thread();$r=$this->send($t,'Xem trạng thái đơn của tôi',['order_id'=>$order->order_id])->assertOk()->assertJsonPath('data.messages.1.payload.mode','ACCOUNT');$this->assertStringNotContainsString('Private home',$r->getContent());$this->assertStringNotContainsString('private-contact',$r->getContent());$this->send($t,'Xem đơn người khác',['order_id'=>$other->order_id])->assertNotFound();Http::assertNothingSent();
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());$this->getJson('/api/assistant/threads/'.$t['thread']['id'])->assertForbidden();
    }
    public function test_guest_can_claim_then_handoff_once_with_context_and_no_automatic_actions():void {
        Event::fake([\App\Events\AdviceUpdated::class]);$t=$this->thread();$this->send($t,'Tôi muốn khiếu nại và hoàn tiền')->assertOk()->assertJsonPath('data.messages.1.payload.needs_human',true);Sanctum::actingAs($this->buyer());$path='/api/assistant/threads/'.$t['thread']['id'];$this->withHeader('X-Assistant-Token',$t['guest_token'])->postJson($path.'/claim')->assertOk();$this->assertNull(AssistantThread::find($t['thread']['id'])->guest_hash);$first=$this->postJson($path.'/handoff')->assertOk()->json('data.conversation_id');$this->postJson($path.'/handoff')->assertJsonPath('data.conversation_id',$first);$this->assertDatabaseCount('advice_messages',1);$this->assertStringContainsString('khiếu nại',AdviceMessage::first()->body);$this->send($t,'Gửi tiếp tin nhắn')->assertUnprocessable();$this->assertDatabaseCount('orders',0);$this->assertDatabaseCount('wallet_entries',0);
    }
    public function test_feedback_deletion_and_admin_statistics_permissions():void {
        $t=$this->thread();$this->send($t,'Phí giao hàng bao nhiêu?')->assertOk();$id=AssistantMessage::where('role','ASSISTANT')->value('id');$path='/api/assistant/threads/'.$t['thread']['id'];$this->withHeader('X-Assistant-Token',$t['guest_token'])->postJson($path.'/messages/'.$id.'/feedback',['helpful'=>true])->assertOk();$this->getJson('/api/admin/assistant')->assertUnauthorized();Sanctum::actingAs($this->buyer());$this->getJson('/api/admin/assistant')->assertForbidden();Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());$this->getJson('/api/admin/assistant')->assertOk()->assertJsonPath('data.helpful',1)->assertJsonMissingPath('data.api_key');$this->withHeader('X-Assistant-Token',$t['guest_token'])->deleteJson($path)->assertOk();$this->assertDatabaseCount('assistant_messages',0);
    }
}
