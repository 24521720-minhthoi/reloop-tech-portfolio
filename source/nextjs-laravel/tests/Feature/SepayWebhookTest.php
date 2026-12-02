<?php
namespace Tests\Feature;

use App\Mail\OrderUpdateMail;
use App\Models\{DevicePassport,DeviceUnit,Listing,Order,PassportVersion,ProductModel,User};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SepayWebhookTest extends TestCase
{
    use RefreshDatabase;
    private string $path='/api/payments/sepay/webhook';
    protected function setUp():void{parent::setUp();$this->seed(InitMasterDataSeeder::class);config(['sepay.enabled'=>true,'sepay.api_key'=>'receiver-test-key','sepay.test_account'=>'1234567890']);Mail::fake();Sanctum::actingAs(User::where('email','buyer@reloop.vn')->firstOrFail());}
    private function payable(string $method='SANDBOX'):array {
        $u=DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id,'ownership_status'=>'COMPANY','physical_status'=>'AVAILABLE']);$p=DevicePassport::create(['device_unit_id'=>$u->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);$v=PassportVersion::create(['passport_id'=>$p->passport_id,'version_number'=>1,'snapshot_data'=>['grade_code'=>'GRADE_A']]);$l=Listing::create(['device_unit_id'=>$u->device_unit_id,'passport_version_id'=>$v->version_id,'title'=>'Máy thử SePay','price'=>8900000,'status'=>'ACTIVE']);
        $o=$this->postJson('/api/buyer/checkout',array_replace($this->checkoutDetails(),['listing_ids'=>[$l->listing_id],'payment_method'=>$method]))->assertCreated()->json('data');$pay=$this->postJson('/api/buyer/orders/'.$o['order_id'].'/pay')->assertCreated()->json('data');
        return [$o,$l,['id'=>123456,'accountNumber'=>'1234567890','transferType'=>'in','transferAmount'=>(int)$pay['amount'],'code'=>$pay['transfer_reference'],'content'=>$pay['transfer_reference'].' thanh toan','referenceCode'=>'SEPAY-TEST-REF']];
    }
    private function send(array $d){return $this->withHeader('Authorization','Apikey receiver-test-key')->postJson($this->path,$d);}
    public function test_authenticated_test_payment_applies_once_and_an_extra_payment_needs_review():void{
        [$o,$l,$d]=$this->payable();$this->send($d)->assertOk()->assertJsonPath('success',true)->assertJsonPath('status','APPLIED');$this->send($d)->assertOk()->assertJsonPath('duplicate',true);
        $this->assertDatabaseHas('orders',['order_id'=>$o['order_id'],'status'=>'PAID']);$this->assertSame('SOLD',$l->fresh()->status);$this->assertDatabaseCount('payment_callbacks',1);$this->assertDatabaseCount('sepay_webhook_events',1);
        $d['id']++;$this->send($d)->assertOk()->assertJsonPath('status','EXTRA_PAYMENT_REVIEW');$this->assertDatabaseCount('payment_callbacks',1);
    }
    public function test_missing_or_wrong_key_cannot_change_payments_or_store_events():void{
        [$o,$l,$d]=$this->payable();$this->postJson($this->path,$d)->assertUnauthorized();$this->withHeader('Authorization','Apikey wrong-test-key')->postJson($this->path,$d)->assertUnauthorized();$this->assertDatabaseCount('sepay_webhook_events',0);$this->assertSame('RESERVED',$l->fresh()->status);
    }
    public function test_outgoing_wrong_account_and_wrong_amount_are_recorded_without_paying():void{
        [$o,$l,$d]=$this->payable();foreach([['transferType'=>'out'],['accountNumber'=>'999999'],['transferAmount'=>1]] as $index=>$change){$payload=array_replace($d,$change,['id'=>200000+$index]);$this->send($payload)->assertOk();}
        $this->assertSame(['IGNORED_OUTGOING','ACCOUNT_MISMATCH','AMOUNT_MISMATCH'],DB::table('sepay_webhook_events')->orderBy('id')->pluck('status')->all());$this->assertDatabaseHas('payments',['order_id'=>$o['order_id'],'status'=>'PENDING']);$this->assertSame('RESERVED',$l->fresh()->status);
    }
    public function test_conflicting_reused_sepay_id_is_rejected():void{
        [$o,$l,$d]=$this->payable();$this->send($d)->assertOk();$d['transferAmount']=1;$this->send($d)->assertConflict();$this->assertDatabaseCount('payment_callbacks',1);
    }
    public function test_missing_bank_configuration_can_be_retried_after_configuration_is_completed():void{
        [$o,$l,$d]=$this->payable();config(['sepay.test_account'=>null]);$this->send($d)->assertOk()->assertJsonPath('status','PENDING_CONFIGURATION');$this->assertSame('RESERVED',$l->fresh()->status);config(['sepay.test_account'=>'1234567890']);$this->send($d)->assertOk()->assertJsonPath('status','APPLIED');$this->assertDatabaseCount('sepay_webhook_events',1);
    }
    public function test_late_test_payment_is_reviewed_and_does_not_restore_an_expired_order():void{
        [$o,$l,$d]=$this->payable();$this->travel(11)->minutes();$this->send($d)->assertOk()->assertJsonPath('status','REVIEW');$this->assertDatabaseHas('payments',['order_id'=>$o['order_id'],'status'=>'REFUND_PENDING']);$this->assertDatabaseHas('orders',['order_id'=>$o['order_id'],'status'=>'EXPIRED']);$this->assertNotSame('SOLD',$l->fresh()->status);
    }
    public function test_test_endpoint_never_pays_a_live_banking_order_and_is_disabled_in_production():void{
        [$o,$l,$d]=$this->payable();$order=Order::find($o['order_id']);$order->update(['payment_method'=>'BANKING']);$order->payments()->first()->transactions()->update(['provider'=>'BANKING']);$this->send($d)->assertOk()->assertJsonPath('status','UNMATCHED');$this->assertSame('RESERVED',$l->fresh()->status);$this->app['env']='production';$d['id']++;$this->send($d)->assertNotFound();
    }
    public function test_invalid_payload_is_rejected_without_marking_any_order_paid():void{
        $this->send(['id'=>1])->assertUnprocessable();$this->assertDatabaseCount('sepay_webhook_events',0);$this->getJson($this->path)->assertOk()->assertJsonPath('service','ReLoop SePay webhook')->assertJsonMissingPath('api_key');
    }

    private function live(): void
    {
        config(['sepay.mode'=>'live', 'sepay.live_checkout'=>true, 'checkout.bank_bin'=>'970423', 'checkout.bank_name'=>'TPBank', 'checkout.bank_account'=>'1234567890', 'checkout.bank_account_name'=>'TEST RECIPIENT']);
    }

    private function livePayload(): array
    {
        $this->live();
        [$order,$listing,$data]=$this->payable('BANKING');
        $data['gateway']='TPBank';
        return [$order,$listing,$data];
    }

    public function test_live_qr_contains_destination_amount_and_reference_and_cannot_be_simulated(): void
    {
        [$order,$listing,$data]=$this->livePayload();
        $pay=$this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertCreated()
            ->assertJsonPath('data.is_sandbox',false)->assertJsonPath('data.automatic_confirmation',true)
            ->assertJsonPath('data.bank.account_name','TEST RECIPIENT')->assertJsonPath('data.bank.account','1234567890')->json('data');
        $this->assertStringContainsString('970423',$pay['qr_code']);
        $this->assertStringContainsString('1234567890',$pay['qr_code']);
        $this->assertStringContainsString((string)$data['transferAmount'],$pay['qr_code']);
        $this->assertStringContainsString($data['code'],$pay['qr_code']);
        $options=$this->getJson('/api/checkout/options')->assertOk()->json('data.payment_methods');
        $this->assertContains('BANKING',array_column($options,'code'));
        $this->assertNotContains('SANDBOX',array_column($options,'code'));
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/sandbox-payment',['transaction_id'=>$pay['transaction_id']])->assertNotFound();
        $this->postJson('/api/payment/callback',['transaction_id'=>$pay['transaction_id'],'amount'=>$data['transferAmount'],'status'=>'SUCCESS'])->assertForbidden();
        $this->assertSame('RESERVED',$listing->fresh()->status);
    }

    public function test_live_receipt_applies_once_sends_one_receipt_and_preserves_its_audit(): void
    {
        [$order,$listing,$data]=$this->livePayload();
        $this->send($data)->assertOk()->assertJsonPath('mode','live')->assertJsonPath('status','APPLIED');
        $this->send($data)->assertOk()->assertJsonPath('duplicate',true);
        $this->assertDatabaseHas('orders',['order_id'=>$order['order_id'],'status'=>'PAID']);
        $this->assertSame('SOLD',$listing->fresh()->status);
        $this->assertDatabaseCount('payment_callbacks',1);
        $this->assertDatabaseHas('sepay_webhook_events',['mode'=>'live','transfer_reference'=>$data['code'],'account_last_four'=>'7890','status'=>'APPLIED']);
        Mail::assertSent(OrderUpdateMail::class,2);
        $payload=DB::table('payment_callbacks')->first()->payload;
        $this->assertStringContainsString('SEPAY_LIVE',$payload);
        $data['id']++;$data['referenceCode']='ANOTHER-REAL-TRANSFER';
        $this->send($data)->assertOk()->assertJsonPath('status','EXTRA_PAYMENT_REVIEW');
        Mail::assertSent(OrderUpdateMail::class,2);
    }

    public function test_live_underpayment_overpayment_wrong_bank_and_wrong_account_never_confirm_an_order(): void
    {
        [$order,$listing,$data]=$this->livePayload();
        foreach ([['transferAmount'=>$data['transferAmount']-1],['transferAmount'=>$data['transferAmount']+1],['accountNumber'=>'9999999999'],['gateway'=>'Vietcombank']] as $index=>$change) {
            $this->send(array_replace($data,$change,['id'=>500000+$index]))->assertOk();
        }
        $this->assertSame(['AMOUNT_MISMATCH','AMOUNT_MISMATCH','ACCOUNT_MISMATCH','BANK_MISMATCH'],DB::table('sepay_webhook_events')->orderBy('id')->pluck('status')->all());
        $this->assertDatabaseHas('orders',['order_id'=>$order['order_id'],'status'=>'PENDING_PAYMENT']);
        $this->assertSame('RESERVED',$listing->fresh()->status);
        $this->assertDatabaseCount('payment_callbacks',0);
    }

    public function test_same_bank_reference_cannot_pay_two_different_orders(): void
    {
        [$first,,$data]=$this->livePayload();$this->send($data)->assertOk()->assertJsonPath('status','APPLIED');
        [$second,$listing,$other]=$this->payable('BANKING');$other['gateway']='TPBank';$other['id']++;
        $this->send($other)->assertOk()->assertJsonPath('status','DUPLICATE_REFERENCE_REVIEW');
        $this->assertDatabaseHas('orders',['order_id'=>$second['order_id'],'status'=>'PENDING_PAYMENT']);
        $this->assertSame('RESERVED',$listing->fresh()->status);$this->assertDatabaseCount('payment_callbacks',1);
    }

    public function test_live_unknown_or_ambiguous_references_are_reviewable_without_payment(): void
    {
        [$order,,$data]=$this->livePayload();$unknown=array_replace($data,['code'=>null,'content'=>'Khach quen noi dung']);
        $this->send($unknown)->assertOk()->assertJsonPath('status','UNMATCHED');
        $data['id']++;$data['content'].=' RL0123456789abcdefabcd';
        $this->send($data)->assertOk()->assertJsonPath('status','AMBIGUOUS_REFERENCE');
        $this->assertDatabaseCount('payment_callbacks',0);
    }

    public function test_live_never_settles_an_old_sandbox_order(): void
    {
        [$order,$listing,$data]=$this->payable();$this->live();$data['gateway']='TPBank';
        $this->send($data)->assertOk()->assertJsonPath('status','UNMATCHED');
        $this->assertSame('RESERVED',$listing->fresh()->status);$this->assertDatabaseCount('payment_callbacks',0);
    }

    public function test_live_late_payment_after_cancellation_requires_refund_without_restoring_stock(): void
    {
        [$order,$listing,$data]=$this->livePayload();
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();
        $this->send($data)->assertOk()->assertJsonPath('status','REVIEW');
        $this->assertDatabaseHas('orders',['order_id'=>$order['order_id'],'status'=>'CANCELLED']);
        $this->assertDatabaseHas('payments',['order_id'=>$order['order_id'],'status'=>'REFUND_PENDING']);
        $this->assertSame('ACTIVE',$listing->fresh()->status);
    }

    public function test_live_is_allowed_in_production_but_requires_valid_key_and_bank_metadata(): void
    {
        [$order,,$data]=$this->livePayload();$this->app['env']='production';
        $this->withHeader('Authorization','Apikey wrong-key')->postJson($this->path,$data)->assertUnauthorized();
        $incomplete=$data;unset($incomplete['gateway']);$this->send($incomplete)->assertUnprocessable();
        $this->send($data)->assertOk()->assertJsonPath('status','APPLIED');
        $this->assertDatabaseCount('payment_callbacks',1);
    }

    public function test_admin_can_review_mismatches_without_marking_the_order_paid_or_exposing_keys(): void
    {
        [$order,$listing,$data]=$this->livePayload();$data['transferAmount']=1;
        $this->send($data)->assertOk()->assertJsonPath('status','AMOUNT_MISMATCH');
        $event=DB::table('sepay_webhook_events')->first();
        $this->getJson('/api/admin/payments/sepay')->assertForbidden();
        $this->postJson('/api/admin/payments/sepay/events/'.$event->id.'/review',['note'=>'Khach chuyen thieu tien'])->assertForbidden();
        Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());
        $result=$this->getJson('/api/admin/payments/sepay?mode=live&needs_review=1')->assertOk()
            ->assertJsonPath('data.summary.needs_review',1)->assertJsonPath('data.events.data.0.order_id',$order['order_id'])
            ->assertJsonPath('data.configuration.account_last_four','7890');
        $this->assertStringNotContainsString('receiver-test-key',$result->getContent());
        $this->assertStringNotContainsString('1234567890',$result->getContent());
        $this->postJson('/api/admin/payments/sepay/events/'.$event->id.'/review',['note'=>'Da lien he khach, doi soat phan chuyen thieu.'])->assertOk();
        $this->postJson('/api/admin/payments/sepay/events/'.$event->id.'/review',['note'=>'Khong duoc ghi de lich su kiem tra.'])->assertConflict();
        $this->getJson('/api/admin/payments/sepay?needs_review=1')->assertOk()->assertJsonPath('data.events.total',0);
        $this->getJson('/api/admin/payments/sepay?q='.$order['order_id'])->assertOk()->assertJsonPath('data.events.total',1);
        $this->assertSame('RESERVED',$listing->fresh()->status);$this->assertDatabaseCount('payment_callbacks',0);
    }

    public function test_paused_live_checkout_hides_qr_but_still_receives_existing_bank_payments(): void
    {
        [$order,$listing,$data]=$this->livePayload();config(['sepay.live_checkout'=>false]);
        $options=$this->getJson('/api/checkout/options')->assertOk()->json('data.payment_methods');
        $this->assertNotContains('BANKING',array_column($options,'code'));
        $this->assertContains('COD',array_column($options,'code'));
        $this->postJson('/api/buyer/orders/'.$order['order_id'].'/pay')->assertUnprocessable();
        $this->postJson('/api/buyer/checkout',array_replace($this->checkoutDetails(),['listing_ids'=>[$listing->listing_id],'payment_method'=>'BANKING']))->assertUnprocessable();
        $this->send($data)->assertOk()->assertJsonPath('status','APPLIED');
        $this->assertDatabaseHas('orders',['order_id'=>$order['order_id'],'status'=>'PAID']);
    }
}
