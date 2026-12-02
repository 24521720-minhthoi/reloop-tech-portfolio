<?php

namespace Tests\Feature;

use App\Models\AssistantMessage;
use App\Services\AssistantModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssistantProviderFallbackTest extends TestCase
{
    use RefreshDatabase;
    private array $sources=[['id'=>'policy-shipping','title'=>'Phí giao hàng','text'=>'Phí giao hàng tiêu chuẩn là 30.000 đồng.','url'=>'/shop','kind'=>'policy']];
    private string $question='Phí giao hàng tiêu chuẩn là bao nhiêu?';
    protected function setUp():void
    {
        parent::setUp();
        config(['assistant.provider'=>'gemini','assistant.model'=>'test-gemini-model','assistant.api_key'=>'test-google-secret','assistant.fallback_provider'=>'groq','assistant.groq_api_key'=>'test-groq-secret','assistant.groq_model'=>'openai/gpt-oss-120b','assistant.daily_calls'=>200]);
        Http::preventStrayRequests();
    }
    private function answer(array $override=[]):string{return json_encode($override+['answer'=>'Phí giao hàng tiêu chuẩn là 30.000 đồng.','source_ids'=>['policy-shipping'],'needs_human'=>false]);}
    private function gemini(?string $text=null):array{return ['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>$text??$this->answer()]]]]]];}
    private function groq(?string $text=null):array{return ['choices'=>[['finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>$text??$this->answer()]]]];}
    private function generate(?string $question=null,array $history=[]):?array{return app(AssistantModel::class)->generate($question??$this->question,$this->sources,$history);}

    public function test_primary_success_does_not_send_a_second_billable_request():void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*'=>Http::response($this->gemini())]);
        $r=$this->generate();$this->assertSame('gemini',$r['_provider']);$this->assertFalse($r['_fallback']);Http::assertSentCount(1);
        $this->assertSame(1,app(AssistantModel::class)->report()['calls_today']);
    }

    public function test_rate_limit_falls_back_once_skips_during_cooldown_and_recovers():void
    {
        $googleCalls=0;$groqRequest=null;
        Http::fake([
            'https://generativelanguage.googleapis.com/*'=>function($r)use(&$googleCalls){$googleCalls++;return $googleCalls===1?Http::response([],429,['Retry-After'=>'60']):Http::response($this->gemini());},
            'https://api.groq.com/*'=>function($r)use(&$groqRequest){$groqRequest=$r;return Http::response($this->groq());},
        ]);
        $r=$this->generate($this->question.' Email private@example.invalid', [['role'=>'USER','text'=>'Gửi email hidden@example.invalid hoặc gọi 0901234567']]);
        $this->assertSame('groq',$r['_provider']);$this->assertTrue($r['_fallback']);$this->assertSame(['rate_limited','ok'],array_column($r['_attempts'],'result'));
        $this->assertTrue($groqRequest->hasHeader('Authorization','Bearer test-groq-secret'));
        $this->assertSame(true,$groqRequest['response_format']['json_schema']['strict']);
        $body=json_encode($groqRequest->data());foreach(['private@example.invalid','hidden@example.invalid','0901234567','test-google-secret'] as $secret)$this->assertStringNotContainsString($secret,$body);
        $this->generate();$this->assertSame(1,$googleCalls);Http::assertSentCount(3);
        $this->travel(61)->seconds();$r=$this->generate();$this->assertSame('gemini',$r['_provider']);$this->assertFalse($r['_fallback']);$this->assertSame(2,$googleCalls);Http::assertSentCount(4);
        $this->assertNull(app(AssistantModel::class)->report()['chain'][0]['cooldown_until']);
    }

    public function test_connection_failure_switches_to_groq_without_retrying_primary():void
    {
        $calls=0;Http::fake(['https://generativelanguage.googleapis.com/*'=>function()use(&$calls){$calls++;throw new ConnectionException('Test timeout');},'https://api.groq.com/*'=>Http::response($this->groq())]);
        $r=$this->generate();$this->assertSame('groq',$r['_provider']);$this->assertSame('connection_error',$r['_attempts'][0]['result']);$this->assertSame(1,$calls);$this->assertCount(2,$r['_attempts']);Http::assertSentCount(1);
    }

    public function test_both_providers_down_return_search_instead_of_breaking_chat():void
    {
        Http::fake(['*'=>Http::response([],503)]);
        $this->assertNull($this->generate());Http::assertSentCount(2);
        $thread=$this->postJson('/api/assistant/threads')->assertOk()->json('data');
        $this->withHeader('X-Assistant-Token',$thread['guest_token'])->postJson('/api/assistant/threads/'.$thread['thread']['id'].'/messages',['body'=>$this->question,'client_key'=>(string)Str::uuid()])->assertOk()->assertJsonPath('data.messages.1.payload.mode','SEARCH');
        Http::assertSentCount(2);$this->assertDatabaseCount('assistant_messages',2);
    }

    public function test_refusal_is_not_bypassed_by_using_another_provider():void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*'=>Http::response(['candidates'=>[['finishReason'=>'SAFETY']]])]);
        $this->assertNull($this->generate());Http::assertSentCount(1);
    }

    public function test_untrusted_citations_html_and_new_numbers_still_fail_validation():void
    {
        $text='';$invalid=[['source_ids'=>['invented-source']],['answer'=>'<b>Thông tin không hợp lệ</b>'],['answer'=>'Phí là 999.999 đồng.'],['_provider'=>'forged-provider']];
        Http::fake(['https://generativelanguage.googleapis.com/*'=>function()use(&$text){return Http::response($this->gemini($text));},'https://api.groq.com/*'=>Http::response($this->groq())]);
        foreach($invalid as $value){$text=$this->answer($value);config(['assistant.api_key'=>'test-key-'.md5($text)]);$r=$this->generate();$this->assertSame('groq',$r['_provider']);$this->assertSame('invalid_output',$r['_attempts'][0]['result']);}
    }

    public function test_groq_output_uses_the_same_grounding_validation():void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*'=>Http::response([],503),'https://api.groq.com/*'=>Http::response($this->groq($this->answer(['answer'=>'Phí là 999.999 đồng.'])))]);
        $this->assertNull($this->generate());Http::assertSentCount(2);
    }

    public function test_daily_budget_counts_both_attempts_and_cannot_be_bypassed():void
    {
        config(['assistant.daily_calls'=>1]);Http::fake(['https://generativelanguage.googleapis.com/*'=>Http::response([],429)]);
        $this->assertNull($this->generate());$this->assertNull($this->generate());Http::assertSentCount(1);$this->assertSame(1,app(AssistantModel::class)->report()['calls_today']);
    }

    public function test_missing_primary_and_reverse_provider_order_use_separate_credentials():void
    {
        config(['assistant.api_key'=>null]);$outage=false;
        Http::fake(['https://api.groq.com/*'=>function()use(&$outage){return $outage?Http::response([],503):Http::response($this->groq());},'https://generativelanguage.googleapis.com/*'=>function($r){$this->assertTrue($r->hasHeader('x-goog-api-key','dedicated-google-key'));return Http::response($this->gemini());}]);
        $this->assertTrue(app(AssistantModel::class)->configured());$this->assertSame('groq',$this->generate()['_provider']);Http::assertSentCount(1);
        config(['assistant.provider'=>'groq','assistant.fallback_provider'=>'gemini','assistant.gemini_api_key'=>'dedicated-google-key','assistant.gemini_model'=>'dedicated-model']);
        // A different Groq key isolates the next simulated outage from the earlier successful provider.
        config(['assistant.groq_api_key'=>'second-groq-test-key']);
        $outage=true;
        $r=$this->generate();$this->assertSame('gemini',$r['_provider']);$this->assertTrue($r['_fallback']);
    }

    public function test_rotating_a_bad_key_does_not_inherit_its_cooldown():void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*'=>fn($r)=>$r->hasHeader('x-goog-api-key','replacement-test-key')?Http::response($this->gemini()):Http::response([],401),'https://api.groq.com/*'=>Http::response($this->groq())]);
        $this->assertSame('groq',$this->generate()['_provider']);config(['assistant.api_key'=>'replacement-test-key']);$this->assertSame('gemini',$this->generate()['_provider']);Http::assertSentCount(3);
    }

    public function test_fallback_reply_is_persisted_once_with_provider_metadata_and_no_credentials():void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*'=>Http::response([],429),'https://api.groq.com/*'=>Http::response($this->groq())]);
        $t=$this->postJson('/api/assistant/threads')->assertOk()->json('data');$data=['body'=>$this->question,'client_key'=>(string)Str::uuid()];$url='/api/assistant/threads/'.$t['thread']['id'].'/messages';
        $r=$this->withHeader('X-Assistant-Token',$t['guest_token'])->postJson($url,$data)->assertOk()->assertJsonPath('data.messages.1.payload.ai_provider','groq')->assertJsonPath('data.messages.1.payload.ai_fallback',true);
        $this->postJson($url,$data)->assertOk();Http::assertSentCount(2);$this->assertDatabaseCount('assistant_messages',2);
        foreach(['test-google-secret','test-groq-secret'] as $key)$this->assertStringNotContainsString($key,$r->getContent());
        $this->assertSame('groq',AssistantMessage::where('role','ASSISTANT')->first()->payload['ai_provider']);
    }
}
