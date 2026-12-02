<?php
namespace Tests\Feature;
use App\Models\{AdviceConversation,ExpertArticle,LearningAttempt,LearningReward,User,WalletAccount};
use App\Services\{LearningService,ValuationService};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class DiscoveryLearningTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp():void { parent::setUp();$this->seed(InitMasterDataSeeder::class);Sanctum::actingAs(User::where('email','buyer@reloop.vn')->firstOrFail()); }
    private function buyer():User{return User::where('email','buyer@reloop.vn')->firstOrFail();}
    private function pass():LearningAttempt { $service=app(LearningService::class);$attempt=$service->start($this->buyer());$bank=collect(config('learning.questions'))->keyBy('id');$answers=collect($attempt->questions)->mapWithKeys(fn($id)=>[$id=>$bank[$id]['answer']])->all();$this->postJson('/api/buyer/learning/'.$attempt->id.'/submit',['answers'=>$answers])->assertOk()->assertJsonPath('data.score',5);return $attempt->fresh(); }
    public function test_answers_are_hidden_until_submission_and_daily_attempt_cannot_be_farmed():void
    {
        $first=$this->postJson('/api/buyer/learning/start')->assertOk()->assertJsonMissingPath('data.questions.0.answer')->json('data');
        $this->postJson('/api/buyer/learning/start')->assertJsonPath('data.id',$first['id']);
        $this->postJson('/api/buyer/learning/'.$first['id'].'/spin')->assertUnprocessable();
        $this->postJson('/api/buyer/learning/'.$first['id'].'/submit',['answers'=>['fake'=>0]])->assertUnprocessable();
        $attempt=$this->pass();$this->postJson('/api/buyer/learning/'.$attempt->id.'/submit',['answers'=>array_fill_keys($attempt->questions,0)])->assertOk()->assertJsonPath('data.score',5);
        $this->assertDatabaseCount('learning_attempts',1);
    }
    public function test_spin_is_idempotent_wallet_credit_cannot_repeat_and_budget_is_enforced():void
    {
        config(['learning.prizes'=>[['kind'=>'WALLET','amount'=>10000,'weight'=>100,'label'=>'Ví 10k']]]);
        $attempt=$this->pass();$first=$this->postJson('/api/buyer/learning/'.$attempt->id.'/spin')->assertOk()->assertJsonPath('data.status','CREDITED')->json('data');
        $this->postJson('/api/buyer/learning/'.$attempt->id.'/spin')->assertJsonPath('data.id',$first['id']);
        $this->postJson('/api/buyer/learning/rewards/'.$first['id'].'/redeem')->assertOk();
        $this->assertDatabaseCount('wallet_entries',1);$this->assertSame(10000,(int)WalletAccount::where('user_id',$this->buyer()->user_id)->value('balance'));
        $this->travel(1)->days();$next=$this->pass();config(['learning.daily_budget'=>0]);$this->postJson('/api/buyer/learning/'.$next->id.'/spin')->assertUnprocessable();$this->assertFalse($next->fresh()->spun);
    }
    public function test_shipping_voucher_converts_once_and_expired_or_foreign_reward_is_rejected():void
    {
        config(['learning.prizes'=>[['kind'=>'SHIPPING','amount'=>5000,'weight'=>100,'label'=>'Giao hàng 5k']]]);$attempt=$this->pass();
        $reward=$this->postJson('/api/buyer/learning/'.$attempt->id.'/spin')->json('data');
        $this->postJson('/api/buyer/learning/rewards/'.$reward['id'].'/redeem')->assertJsonPath('data.status','CREDITED');
        $this->postJson('/api/buyer/learning/rewards/'.$reward['id'].'/redeem')->assertOk();$this->assertDatabaseCount('wallet_entries',1);
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());$this->postJson('/api/buyer/learning/rewards/'.$reward['id'].'/redeem')->assertForbidden();
    }
    public function test_staff_chat_is_private_persistent_idempotent_and_closes_read_only():void
    {
        $thread=$this->postJson('/api/buyer/advice/conversations',[])->assertOk()->json('data');$id=$thread['id'];$body=['body'=>'Tôi cần tư vấn pin và ngân sách','client_key'=>(string)Str::uuid()];
        $this->postJson('/api/advice/conversations/'.$id.'/messages',$body)->assertOk();$this->postJson('/api/advice/conversations/'.$id.'/messages',$body)->assertOk();$this->assertDatabaseCount('advice_messages',1);
        $this->getJson('/api/advice/conversations/'.$id)->assertJsonPath('data.messages.0.staff',false);
        Sanctum::actingAs(User::where('email','inspector@reloop.vn')->firstOrFail());$this->postJson('/api/advice/conversations/'.$id.'/messages',['body'=>'Nhân viên đã tiếp nhận tư vấn','client_key'=>(string)Str::uuid()])->assertOk();
        $this->postJson('/api/advice/conversations/'.$id.'/close')->assertOk();Sanctum::actingAs($this->buyer());
        $this->postJson('/api/advice/conversations/'.$id.'/messages',['body'=>'Tin nhắn sau khi đã đóng','client_key'=>(string)Str::uuid()])->assertUnprocessable();
        $other=User::create(['full_name'=>'Other test','email'=>'private-advice@example.invalid','password_hash'=>bcrypt('testing-password'),'status'=>'ACTIVE']);\App\Models\UserRole::create(['user_id'=>$other->user_id,'role_id'=>\App\Models\Role::where('role_code','BUYER')->value('role_id')]);Sanctum::actingAs($other);$this->getJson('/api/advice/conversations/'.$id)->assertForbidden();
    }
    public function test_only_admin_can_publish_articles_and_drafts_are_not_public():void
    {
        $article=['title'=>'Cách đọc hồ sơ pin','slug'=>'ho-so-pin-test','category'=>'Điện thoại','summary'=>'Đọc kết quả của đúng máy','body'=>str_repeat('Đọc hồ sơ kiểm định và hỏi khi dữ liệu chưa rõ. ',4),'sources'=>['https://support.apple.com/vi-vn/104999'],'published'=>false];
        $this->postJson('/api/admin/articles',$article)->assertForbidden();Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());
        $row=$this->postJson('/api/admin/articles',$article)->assertOk()->json('data');$this->getJson('/api/advice/articles/'.$article['slug'])->assertNotFound();
        $article['published']=true;$this->putJson('/api/admin/articles/'.$row['id'],$article)->assertOk();$this->getJson('/api/advice/articles/'.$article['slug'])->assertOk();
    }
    public function test_valuation_explanation_names_heuristic_and_sources_without_claiming_market_data():void
    {
        $model=\App\Models\ProductModel::firstOrFail();$value=app(ValuationService::class)->calculateInstantValuation($model->model_id,['cosmetic_condition'=>'LIKE_NEW_99','screen_status'=>'ORIGINAL_INTACT','battery_status'=>'HEALTH_ABOVE_85','accessories'=>'FULL_BOX']);
        $this->assertSame($value['preliminary_price'],$value['explanation']['price']);$this->assertSame('DEMO_FALLBACK',$value['explanation']['source']);$this->assertTrue($value['explanation']['is_demo']);$this->assertSame(0,$value['explanation']['sample_count']);
    }
    public function test_lookup_only_retrieves_public_passport_and_published_articles():void
    {
        $unit=\App\Models\DeviceUnit::create(['model_id'=>\App\Models\ProductModel::firstOrFail()->model_id,'ownership_status'=>'COMPANY','physical_status'=>'AVAILABLE']);
        $passport=\App\Models\DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);
        $version=\App\Models\PassportVersion::create(['passport_id'=>$passport->passport_id,'version_number'=>1,'status'=>'ACTIVE','snapshot_data'=>['grade_code'=>'GRADE_A']]);
        $listing=\App\Models\Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$version->version_id,'title'=>'Test lookup device','price'=>1000000,'status'=>'ACTIVE']);
        foreach([true,false] as $published)ExpertArticle::create(['slug'=>$published?'public-pin':'draft-pin','title'=>'Hướng dẫn pin','category'=>'Điện thoại','summary'=>'Đọc hồ sơ pin','body'=>$published?'Chỉ dùng kết quả kiểm định pin được công bố để đánh giá tình trạng.':'PIN PRIVATE DRAFT SHOULD NOT LEAK','sources'=>[],'published'=>$published]);
        $response=$this->postJson('/api/catalog/listings/'.$listing->listing_id.'/assistant',['question'=>'pin'])->assertOk()->assertJsonPath('data.mode','EVIDENCE_LOOKUP');
        $this->getJson('/api/catalog/listings/'.$listing->listing_id)->assertJsonPath('data.device_passport_tab.checklist.0.status','UNKNOWN')->assertJsonPath('data.device_passport_tab.verified_at',null);
        $this->assertStringNotContainsString('PRIVATE DRAFT',$response->getContent());$this->assertNotEmpty($response->json('data.sources'));
        $this->postJson('/api/catalog/listings/'.$listing->listing_id.'/assistant',['question'=>'unrelatedtermxyz'])->assertJsonCount(0,'data.sources');
        $listing->update(['status'=>'HIDDEN']);
        $this->postJson('/api/catalog/listings/'.$listing->listing_id.'/assistant',['question'=>'pin'])->assertNotFound();
        $this->postJson('/api/v1/assistant/chat-passport',['device_passport_id'=>$passport->passport_id,'question'=>'pin thế nào'])->assertForbidden();
    }
}
