<?php
namespace Tests\Feature;
use App\Mail\JournalSubscriptionMail;
use App\Models\{ExpertArticle,NewsletterSubscription,User};
use App\Services\NewsletterService;
use Database\Seeders\{InitMasterDataSeeder,JournalEditorialSeeder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class JournalTest extends TestCase {
    use RefreshDatabase;
    private function subscribe(array $overrides=[]){return $this->postJson('/api/newsletter/subscribe',$overrides+['email'=>'Journal.Reader@example.invalid','topics'=>['phones'],'consent'=>true]);}
    private function mailToken(bool $confirmed=false):string {$mail=Mail::sent(JournalSubscriptionMail::class,fn($m)=>$m->confirmed===$confirmed)->last();$this->assertNotNull($mail);parse_str(parse_url($mail->actionUrl,PHP_URL_QUERY),$q);return $q['token'];}
    public function test_signup_requires_valid_consent_and_topics_and_remains_pending():void {
        Mail::fake();$this->subscribe(['consent'=>false])->assertUnprocessable();$this->subscribe(['topics'=>['made-up']])->assertUnprocessable();$this->subscribe()->assertOk();
        $row=NewsletterSubscription::firstOrFail();$this->assertSame('journal.reader@example.invalid',$row->email);$this->assertSame('PENDING',$row->status);$this->assertNull($row->topics);$this->assertSame(['phones'],$row->pending_topics);$this->assertNotSame($this->mailToken(),$row->confirmation_hash);
        $this->subscribe(['email'=>'journal.reader@example.invalid'])->assertOk();Mail::assertSentCount(1);$this->assertDatabaseCount('newsletter_subscriptions',1);
    }
    public function test_confirm_and_unsubscribe_are_idempotent_and_old_confirmation_cannot_reactivate():void {
        Mail::fake();$this->subscribe()->assertOk();$token=$this->mailToken();
        $this->getJson('/api/newsletter/confirm?token='.$token)->assertStatus(405);$this->assertSame('PENDING',NewsletterSubscription::first()->status);
        $this->postJson('/api/newsletter/confirm',['token'=>$token])->assertOk();$this->postJson('/api/newsletter/confirm',['token'=>$token])->assertOk();Mail::assertSentCount(2);$this->assertSame('ACTIVE',NewsletterSubscription::first()->status);
        $unsubscribe=$this->mailToken(true);$this->postJson('/api/newsletter/unsubscribe',['token'=>$unsubscribe])->assertOk();$this->postJson('/api/newsletter/unsubscribe',['token'=>$unsubscribe])->assertOk();$this->assertSame('UNSUBSCRIBED',NewsletterSubscription::first()->status);
        $this->postJson('/api/newsletter/confirm',['token'=>$token])->assertUnprocessable();
    }
    public function test_expired_and_forged_tokens_cannot_confirm_and_preferences_need_confirmation():void {
        Mail::fake();$this->subscribe()->assertOk();$token=$this->mailToken();$this->postJson('/api/newsletter/confirm',['token'=>str_repeat('a',64)])->assertUnprocessable();
        $this->travel(25)->hours();$this->postJson('/api/newsletter/confirm',['token'=>$token])->assertUnprocessable();$this->assertSame('PENDING',NewsletterSubscription::first()->status);
        $this->subscribe()->assertOk();$token=$this->mailToken();$this->postJson('/api/newsletter/confirm',['token'=>$token])->assertOk();$this->travel(2)->minutes();$this->subscribe(['topics'=>['computing']])->assertOk();$this->assertSame(['phones'],NewsletterSubscription::first()->topics);
        $this->postJson('/api/newsletter/confirm',['token'=>$this->mailToken()])->assertOk();$this->assertSame(['computing'],NewsletterSubscription::first()->topics);
    }
    public function test_mail_failure_does_not_activate_or_claim_success():void {
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP unavailable'));
        $this->subscribe()->assertStatus(503);$this->assertSame('PENDING',NewsletterSubscription::first()->status);$this->assertNull(NewsletterSubscription::first()->last_requested_at);
    }
    public function test_subscriber_list_is_admin_only_and_never_returns_token_hashes():void {
        $this->seed(InitMasterDataSeeder::class);Mail::fake();$this->subscribe()->assertOk();$this->getJson('/api/admin/newsletter')->assertUnauthorized();
        Sanctum::actingAs(User::where('email','buyer@reloop.vn')->firstOrFail());$this->getJson('/api/admin/newsletter')->assertForbidden();
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());$this->getJson('/api/admin/newsletter?status=PENDING&q=journal.reader')->assertOk()->assertJsonPath('data.total',1)->assertJsonMissingPath('data.data.0.confirmation_hash')->assertJsonMissingPath('data.data.0.unsubscribe_hash');
    }
    public function test_public_read_count_is_daily_and_drafts_are_never_counted():void {
        $this->seed(JournalEditorialSeeder::class);$row=ExpertArticle::where('published',true)->firstOrFail();$reader=['reader_key'=>(string)Str::uuid()];
        $this->postJson('/api/advice/articles/'.$row->slug.'/view',$reader)->assertOk();$this->postJson('/api/advice/articles/'.$row->slug.'/view',$reader)->assertOk();$this->assertSame(1,$row->fresh()->views_count);$this->assertDatabaseCount('article_reads',1);
        $this->travel(1)->days();$this->postJson('/api/advice/articles/'.$row->slug.'/view',$reader)->assertOk();$this->assertSame(2,$row->fresh()->views_count);$row->update(['published'=>false]);$this->postJson('/api/advice/articles/'.$row->slug.'/view',$reader)->assertNotFound();
    }
    public function test_editor_metadata_validates_and_seed_preserves_admin_changes():void {
        $this->seed(InitMasterDataSeeder::class);$this->seed(JournalEditorialSeeder::class);$row=ExpertArticle::where('slug','doc-ho-so-may-cu')->firstOrFail();$row->update(['title'=>'Tiêu đề do biên tập sửa','section'=>'reloop','cover_image'=>config('journal.images')[0]]);$this->seed(JournalEditorialSeeder::class);$this->assertSame('Tiêu đề do biên tập sửa',$row->fresh()->title);$this->assertSame('reloop',$row->fresh()->section);
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());$payload=['title'=>'Tư vấn thử nghiệm','slug'=>'journal-test-editor','category'=>'Laptop','summary'=>'Tư vấn có nguồn','body'=>str_repeat('Chỉ đọc các kết quả kiểm định đã được công bố. ',4),'sources'=>[],'published'=>true,'section'=>'computing','tags'=>['Laptop'],'cover_image'=>config('journal.images')[2],'featured'=>true];
        $this->postJson('/api/admin/articles',$payload)->assertOk()->assertJsonPath('data.section','computing')->assertJsonPath('data.tags.0','Laptop')->assertJsonPath('data.featured',true);
        $payload['slug']='invalid-cover';$payload['cover_image']='https://example.invalid/pixel.jpg';$this->postJson('/api/admin/articles',$payload)->assertUnprocessable();
    }
}
