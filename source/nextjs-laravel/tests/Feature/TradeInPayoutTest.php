<?php

namespace Tests\Feature;

use App\Mail\TradeInPayoutMail;
use App\Models\{DeviceUnit, Inspection, Payout, ProductModel, Role, TradeInRequest, User, UserRole, Valuation};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TradeInPayoutTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp();$this->seed(InitMasterDataSeeder::class);Mail::fake();$this->actor('buyer'); }
    private function actor(string $name): User { $user=User::where('email',$name.'@reloop.vn')->firstOrFail();Sanctum::actingAs($user);return $user; }
    private function offer(): TradeInRequest
    {
        $buyer=$this->actor('buyer');
        $trade=TradeInRequest::create(['user_id'=>$buyer->user_id,'model_id'=>ProductModel::firstOrFail()->model_id,'status'=>'VALUATED','logistics_status'=>'FINAL_QUOTE_PENDING','preliminary_price'=>8000000]);
        $inspection=Inspection::create(['request_id'=>$trade->request_id,'inspector_id'=>User::where('email','inspector@reloop.vn')->value('user_id'),'status'=>'COMPLETED']);
        Valuation::create(['inspection_id'=>$inspection->inspection_id,'final_price'=>8000000,'status'=>'PENDING','expired_at'=>now()->addDay()]);return $trade;
    }
    private function account(array $more=[]): array { return array_replace(['expected_version'=>0,'bank_bin'=>'970436','account_number'=>'1234567890','account_name'=>'NGUYEN VAN TEST','confirmed'=>true],$more); }
    private function save(TradeInRequest $trade,array $more=[])
    { return $this->putJson('/api/buyer/trade-in/'.$trade->request_id.'/payout-details',$this->account($more)); }
    private function accept(TradeInRequest $trade): string
    { return $this->postJson('/api/v1/trade-in/'.$trade->request_id.'/respond',['decision'=>'ACCEPT','valuation_id'=>$trade->valuations()->latest()->first()->valuation_id])->assertOk()->json('data.payout.payout_id'); }
    private function prepare(string $id,int $version=1): array
    { $this->actor('admin');return $this->postJson('/api/admin/payouts/'.$id.'/prepare',['details_version'=>$version,'amount'=>8000000,'confirmed'=>true])->assertOk()->json('data'); }
    private function confirmation(array $prepared,array $more=[]): array
    { return array_replace(['amount'=>8000000,'preparation_token'=>$prepared['preparation_token'],'payment_reference'=>'BANK-TEST-REF-001','serial_number'=>'PAYOUT-SERIAL-001','recipient_confirmed'=>true,'transfer_confirmed'=>true],$more); }

    public function test_recipient_is_owner_only_encrypted_and_not_exposed_through_general_models(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk()->assertJsonPath('data.details.account_number','1234567890');
        $raw=DB::table('trade_in_requests')->where('request_id',$trade->request_id)->value('payout_details');$this->assertStringNotContainsString('1234567890',$raw);
        $this->assertStringNotContainsString('1234567890',$this->getJson('/api/v1/trade-in/'.$trade->request_id)->getContent());
        $id=$this->accept($trade);$raw=DB::table('payouts')->where('payout_id',$id)->value('beneficiary');$this->assertStringNotContainsString('1234567890',$raw);
        $this->actor('admin');$list=$this->getJson('/api/admin/payouts')->assertOk()->assertJsonPath('data.0.beneficiary_ready',true);$this->assertStringNotContainsString('1234567890',$list->getContent());
        $this->getJson('/api/admin/payouts/'.$id)->assertOk()->assertJsonPath('data.beneficiary.account_number','1234567890');
        $this->actor('inspector');$this->getJson('/api/buyer/trade-in/'.$trade->request_id.'/payout')->assertForbidden();$this->getJson('/api/admin/payouts/'.$id)->assertForbidden();
        $other=User::create(['full_name'=>'Other seller','email'=>'other-seller@example.invalid','password_hash'=>bcrypt('test-password'),'status'=>'ACTIVE']);UserRole::create(['user_id'=>$other->user_id,'role_id'=>Role::where('role_code','BUYER')->value('role_id')]);Sanctum::actingAs($other);
        $this->getJson('/api/buyer/trade-in/'.$trade->request_id.'/payout')->assertNotFound();$this->save($trade)->assertNotFound();
    }
    public function test_accepted_legacy_offer_without_bank_details_cannot_be_paid_or_prepared(): void
    {
        $trade=$this->offer();$id=$this->accept($trade);$this->actor('admin');
        $this->getJson('/api/admin/payouts/'.$id)->assertOk()->assertJsonPath('data.missing_details',true)->assertJsonPath('data.qr_code',null);
        $this->postJson('/api/admin/payouts/'.$id.'/prepare',['details_version'=>1,'amount'=>8000000,'confirmed'=>true])->assertUnprocessable();
        $this->postJson('/api/admin/payouts/'.$id.'/approve',['serial_number'=>'NO-BYPASS'])->assertUnprocessable();
        $this->assertDatabaseCount('device_units',0);Mail::assertSent(TradeInPayoutMail::class,1);
    }
    public function test_invalid_bank_account_confirmation_and_stale_versions_are_rejected(): void
    {
        $trade=$this->offer();foreach ([['bank_bin'=>'000000'],['account_number'=>'not-account'],['account_name'=>'1234'],['confirmed'=>false]] as $more)$this->save($trade,$more)->assertUnprocessable();
        $this->save($trade)->assertOk();$this->save($trade,['account_number'=>'9999999999'])->assertUnprocessable();
        $id=$this->accept($trade);$this->save($trade,['expected_version'=>1,'account_number'=>'0987654321'])->assertOk();$this->actor('admin');
        $this->postJson('/api/admin/payouts/'.$id.'/prepare',['details_version'=>1,'amount'=>8000000,'confirmed'=>true])->assertUnprocessable();
        $this->assertDatabaseHas('payouts',['payout_id'=>$id,'status'=>'PENDING','details_version'=>2]);
    }
    public function test_prepare_freezes_recipient_and_qr_is_for_seller_not_store_and_does_not_pay(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$id=$this->accept($trade);$prepared=$this->prepare($id);
        $this->assertStringContainsString('970436',$prepared['qr_code']);$this->assertStringContainsString('1234567890',$prepared['qr_code']);$this->assertStringContainsString('8000000',$prepared['qr_code']);$this->assertStringContainsString($prepared['transfer_reference'],$prepared['qr_code']);
        $this->assertStringStartsWith('RP',$prepared['transfer_reference']);$this->assertDatabaseCount('device_units',0);
        $again=$this->prepare($id);$this->assertSame($prepared['preparation_token'],$again['preparation_token']);
        $this->actor('buyer');$this->save($trade,['expected_version'=>1,'account_number'=>'9999999999'])->assertUnprocessable();
        $this->getJson('/api/buyer/trade-in/'.$trade->request_id.'/payout')->assertOk()->assertJsonPath('data.can_edit',false)->assertJsonPath('data.payout.status','PROCESSING');
    }
    public function test_reconcile_requires_real_transfer_attestation_and_is_exactly_once(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$id=$this->accept($trade);$prepared=$this->prepare($id);$path='/api/admin/payouts/'.$id.'/reconcile';
        foreach ([['transfer_confirmed'=>false],['recipient_confirmed'=>false],['amount'=>1],['preparation_token'=>(string)\Illuminate\Support\Str::uuid()],['payment_reference'=>'']] as $more)$this->postJson($path,$this->confirmation($prepared,$more))->assertUnprocessable();
        $this->assertDatabaseCount('device_units',0);
        $first=$this->postJson($path,$this->confirmation($prepared))->assertOk()->assertJsonPath('data.payout.status','PAID_OUT')->json('data.device_unit.device_unit_id');
        $this->postJson($path,$this->confirmation($prepared))->assertOk()->assertJsonPath('data.is_duplicate',true)->assertJsonPath('data.device_unit.device_unit_id',$first);
        $this->postJson($path,$this->confirmation($prepared,['payment_reference'=>'DIFFERENT-REF']))->assertUnprocessable();
        $this->assertDatabaseCount('device_units',1);$this->assertDatabaseHas('trade_in_requests',['request_id'=>$trade->request_id,'status'=>'PAID_OUT']);
        Mail::assertSent(TradeInPayoutMail::class,2);
        $this->actor('buyer');$this->getJson('/api/buyer/trade-in/'.$trade->request_id.'/payout')->assertOk()->assertJsonPath('data.payout.payment_reference','BANK-TEST-REF-001');
        $this->getJson('/api/v1/trade-in/'.$trade->request_id.'/tracking')->assertOk()->assertJsonPath('data.current_status','PAID_OUT');
        $this->save($trade,['expected_version'=>1])->assertUnprocessable();
    }
    public function test_another_admin_cannot_duplicate_the_transfer_or_release_a_colleagues_lock(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$id=$this->accept($trade);$prepared=$this->prepare($id);
        $other=User::create(['full_name'=>'Other admin','email'=>'other-admin@example.invalid','password_hash'=>bcrypt('test-password'),'status'=>'ACTIVE']);UserRole::create(['user_id'=>$other->user_id,'role_id'=>Role::where('role_code','ADMIN')->value('role_id')]);Sanctum::actingAs($other);
        $this->getJson('/api/admin/payouts/'.$id)->assertOk()->assertJsonPath('data.can_reconcile',false)->assertJsonPath('data.qr_code',null)->assertJsonPath('data.preparation_token',null);
        $this->postJson('/api/admin/payouts/'.$id.'/prepare',['details_version'=>1,'amount'=>8000000,'confirmed'=>true])->assertUnprocessable();
        $this->postJson('/api/admin/payouts/'.$id.'/reconcile',$this->confirmation($prepared))->assertUnprocessable();
        $this->postJson('/api/admin/payouts/'.$id.'/cancel-preparation',['preparation_token'=>$prepared['preparation_token'],'note'=>'Attempt to unlock another person transfer.','confirmed_no_transfer'=>true])->assertUnprocessable();
    }
    public function test_opening_an_unpaid_preparation_requires_confirmation_and_invalidates_old_token(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$id=$this->accept($trade);$old=$this->prepare($id);
        $body=['preparation_token'=>$old['preparation_token'],'note'=>'Bank confirmed no transfer was submitted.'];
        $this->postJson('/api/admin/payouts/'.$id.'/cancel-preparation',$body)->assertUnprocessable();
        $this->postJson('/api/admin/payouts/'.$id.'/cancel-preparation',$body+['confirmed_no_transfer'=>true])->assertOk()->assertJsonPath('data.payout.status','PENDING');
        $this->actor('buyer');$this->save($trade,['expected_version'=>1,'account_number'=>'0987654321'])->assertOk();$new=$this->prepare($id,2);
        $this->assertNotSame($old['preparation_token'],$new['preparation_token']);$this->assertStringContainsString('0987654321',$new['qr_code']);
        $this->postJson('/api/admin/payouts/'.$id.'/reconcile',$this->confirmation($old))->assertUnprocessable();
    }
    public function test_bank_reference_cannot_be_reused_for_a_second_seller_payment(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$first=$this->accept($trade);$prepared=$this->prepare($first);
        $this->postJson('/api/admin/payouts/'.$first.'/reconcile',$this->confirmation($prepared))->assertOk();
        $trade=$this->offer();$this->save($trade)->assertOk();$second=$this->accept($trade);$prepared=$this->prepare($second);
        $this->postJson('/api/admin/payouts/'.$second.'/reconcile',$this->confirmation($prepared,['serial_number'=>'SECOND-PAYOUT-SERIAL']))->assertUnprocessable();
        $this->assertDatabaseCount('device_units',1);$this->assertDatabaseHas('payouts',['payout_id'=>$second,'status'=>'PROCESSING']);
    }
    public function test_sepay_collection_webhook_never_claims_a_seller_payout_was_sent(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$id=$this->accept($trade);$prepared=$this->prepare($id);
        config(['sepay.enabled'=>true,'sepay.mode'=>'live','sepay.api_key'=>'test-sepay','checkout.bank_bin'=>'970423','checkout.bank_name'=>'TPBank','checkout.bank_account'=>'9999999999','checkout.bank_account_name'=>'TEST STORE']);
        $payload=['id'=>10001,'gateway'=>'TPBank','accountNumber'=>'9999999999','transferType'=>'in','transferAmount'=>8000000,'content'=>$prepared['transfer_reference'],'referenceCode'=>'SELLER-PAYOUT-TEST'];
        $this->withHeader('Authorization','Apikey test-sepay')->postJson('/api/payments/sepay/webhook',$payload)->assertOk()->assertJsonPath('status','UNMATCHED');
        $payload['id']++;$payload['transferType']='out';$this->withHeader('Authorization','Apikey test-sepay')->postJson('/api/payments/sepay/webhook',$payload)->assertOk()->assertJsonPath('status','IGNORED_OUTGOING');
        $this->assertDatabaseHas('payouts',['payout_id'=>$id,'status'=>'PROCESSING']);$this->assertDatabaseCount('device_units',0);
    }
    public function test_mail_failure_does_not_rollback_payout_or_inventory_and_receipt_can_retry(): void
    {
        $trade=$this->offer();$this->save($trade)->assertOk();$id=$this->accept($trade);$prepared=$this->prepare($id);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Simulated mail transport failure.'));
        $path='/api/admin/payouts/'.$id.'/reconcile';$body=$this->confirmation($prepared);
        $this->postJson($path,$body)->assertOk();
        $this->assertDatabaseHas('payouts',['payout_id'=>$id,'status'=>'PAID_OUT','email_status'=>'FAILED','receipt_sent_at'=>null]);
        $this->assertDatabaseCount('device_units',1);
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        Mail::fake();$this->postJson($path,$body)->assertOk()->assertJsonPath('data.is_duplicate',true);
        Mail::assertSent(TradeInPayoutMail::class,1);$this->assertNotNull(Payout::findOrFail($id)->receipt_sent_at);$this->assertDatabaseCount('device_units',1);
    }
}
