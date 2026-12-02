<?php

namespace Tests\Feature;

use App\Models\{CarrierEvent,CarrierShipment,GradingPolicy,ProductModel,ShippingQuote,TradeInRequest,User};
use App\Services\{BuyerService,GhnStagingGateway};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Http,Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class C2BGhnShippingTest extends TestCase
{
    use RefreshDatabase;
    private array $remote=[];
    private bool $lostCreateReply=false;
    private array $parcel=['direction'=>'INBOUND','weight_g'=>700,'length_cm'=>30,'width_cm'=>20,'height_cm'=>10];
    private array $address=['name'=>'NGUOI BAN TEST','phone'=>'0901234567','province'=>'Hồ Chí Minh','ward'=>'Phường Sài Gòn','province_id'=>1000001,'ward_id'=>2000001,'address'=>'20 duong thu nghiem'];
    protected function setUp():void
    {
        parent::setUp();$this->seed(InitMasterDataSeeder::class);Mail::fake();Http::preventStrayRequests();
        config(['shipping.mode'=>'ghn_staging','shipping.ghn_token'=>'fake-c2b-token','shipping.ghn_shop_id'=>12345,'shipping.ghn_webhook_secret'=>str_repeat('test-hook-',5),
            'shipping.origin'=>['name'=>'KHO RELOOP TEST','phone'=>'0909876543','province'=>'Hồ Chí Minh','ward'=>'Phường Sài Gòn','address'=>'10 kho thu nghiem']]);
        Http::fake([GhnStagingGateway::BASE.'/*'=>function($r){$path=parse_url($r->url(),PHP_URL_PATH);$data=[];
            if(str_ends_with($path,'/shop/all'))$data=['shops'=>[['_id'=>12345,'name'=>'Kho test','phone'=>'0909876543','address'=>'10 kho thu nghiem','status'=>1]]];
            elseif(str_ends_with($path,'/province/all'))$data=[['_id'=>1000001,'name'=>'Hồ Chí Minh','status'=>1]];
            elseif(str_ends_with($path,'/ward/all-by-province-id'))$data=[['_id'=>2000001,'name'=>'Phường Sài Gòn','status'=>1]];
            elseif(str_ends_with($path,'/preview'))$data=['total_fee'=>31000,'fee'=>[],'order_code'=>''];
            elseif(str_ends_with($path,'/create')){$code='C2BTEST'.(count($this->remote)+1);$this->remote[$code]=['order_code'=>$code,'client_order_code'=>$r['client_order_code'],'shop_id'=>12345,'status'=>'ready_to_pick','cod_amount'=>0,'updated_date'=>now()->toIso8601String()];if($this->lostCreateReply)throw new ConnectionException('lost reply after carrier accepted');$data=['order_code'=>$code,'total_fee'=>32000];}
            elseif(str_ends_with($path,'/detail')||str_ends_with($path,'/detail-by-client-code')){$data=$this->remote[$r['order_code']??'']??collect($this->remote)->firstWhere('client_order_code',$r['client_order_code']);}
            elseif(str_ends_with($path,'/cancel')){$code=$r['order_codes'][0];$this->remote[$code]['status']='cancel';$this->remote[$code]['client_order_code']='';$this->remote[$code]['updated_date']=now()->addSecond()->toIso8601String();$data=[['order_code'=>$code,'result'=>true]];}
            elseif(str_ends_with($path,'/gen-token'))$data=['token'=>'c2b-print-test-token-12345'];
            else throw new \RuntimeException('Unexpected staging operation');
            return Http::response(['code'=>200,'data'=>$data]);
        }]);$this->buyer();
    }
    private function buyer():User{$u=User::where('email','buyer@reloop.vn')->firstOrFail();Sanctum::actingAs($u);return $u;}
    private function admin():void{Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());}
    private function trade(string $method='DOOR_TO_DOOR_PICKUP'):TradeInRequest{return app(BuyerService::class)->createTradeInRequest($this->buyer()->user_id,['model_id'=>ProductModel::firstOrFail()->model_id,'delivery_method'=>$method,'pickup_contact_name'=>'NGUOI BAN TEST','pickup_contact_phone'=>'0901234567']);}
    private function save(TradeInRequest $t,string $direction='INBOUND'):void{$this->buyer();$this->putJson('/api/trade-in-shipping/'.$t->request_id.'/address',['direction'=>$direction,'expected_version'=>$t->fresh()->carrier_address_version,'address'=>$this->address,'confirmed'=>true])->assertOk();}
    private function quote(TradeInRequest $t,string $direction='INBOUND'):array{$this->admin();return $this->postJson('/api/trade-in-shipping/'.$t->request_id.'/quote',array_replace($this->parcel,['direction'=>$direction]))->assertOk()->json('data');}
    private function create(TradeInRequest $t,string $direction='INBOUND'):array{$q=$this->quote($t,$direction);$data=['direction'=>$direction,'shipping_quote_id'=>$q['id'],'expected_fee'=>$q['fee'],'confirmed'=>true];$s=$this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',$data)->assertOk()->json('data');return [$s,$data];}
    private function hook(array $s,string $status):void{$this->remote[$s['carrier_code']]['status']=$status;$this->remote[$s['carrier_code']]['updated_date']=now()->addSecond()->toIso8601String();$this->withHeader('X-GHN-Webhook-Secret',config('shipping.ghn_webhook_secret'))->postJson('/api/webhooks/shipping/ghn-staging',['ShopID'=>12345,'OrderCode'=>$s['carrier_code'],'ClientOrderCode'=>$s['partner_reference'],'Status'=>'delivered'])->assertOk();}
    private function inspectAndReject(TradeInRequest $t):void
    {
        $this->admin();$this->postJson('/api/operations/trade-in/'.$t->request_id.'/inspect',['final_price'=>4800000,'policy_id'=>GradingPolicy::firstOrFail()->policy_id,'results'=>[['component_name'=>'Pin','pass_status'=>false,'note'=>'Pin test 80 phan tram']]])->assertCreated();
        $this->buyer();$this->postJson('/api/v1/trade-in/'.$t->request_id.'/respond',['decision'=>'REJECT','return_address'=>'20 duong thu nghiem','return_contact_name'=>$this->address['name'],'return_contact_phone'=>$this->address['phone'],'rejection_reason'=>'Khong dong y gia'])->assertOk();
    }

    public function test_inbound_uses_customer_origin_zero_cod_shop_paid_fee_and_is_idempotent():void
    {
        $t=$this->trade();$this->save($t);[$s,$input]=$this->create($t);
        $this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',$input)->assertOk()->assertJsonPath('data.id',$s['id']);$this->assertDatabaseCount('carrier_shipments',1);
        Http::assertSent(fn($r)=>str_ends_with($r->url(),'/create')&&$r['from_name']==='NGUOI BAN TEST'&&$r['to_name']==='KHO RELOOP TEST'&&$r['cod_amount']===0&&$r['payment_type_id']===1&&$r['is_new_from_address']===true);
        $this->buyer();$this->postJson('/api/shipping/shipments/'.$s['id'].'/label-url')->assertOk();
        $this->assertDatabaseCount('payments',0);$this->assertDatabaseCount('payouts',0);
        $this->putJson('/api/trade-in-shipping/'.$t->request_id.'/address',['direction'=>'INBOUND','expected_version'=>1,'address'=>$this->address,'confirmed'=>true])->assertUnprocessable();
    }
    public function test_carrier_delivery_requires_human_intake_before_inspection_then_return_has_separate_code():void
    {
        $t=$this->trade();$this->save($t);[$incoming]=$this->create($t);
        $this->postJson('/api/operations/trade-in/'.$t->request_id.'/status',['status'=>'IN_TRANSIT','note'=>'Khong duoc gia lap GHN'])->assertUnprocessable();
        $this->hook($incoming,'picked');$this->assertSame('IN_TRANSIT',$t->fresh()->logistics_status);
        $this->postJson('/api/operations/trade-in/'.$t->request_id.'/status',['status'=>'WAREHOUSE_RECEIVED','note'=>'Nhan truoc khi GHN giao'])->assertUnprocessable();
        $this->hook($incoming,'delivered');$this->assertSame('WAREHOUSE_ARRIVED',$t->fresh()->logistics_status);
        $this->postJson('/api/operations/trade-in/'.$t->request_id.'/start-inspection',['inspector_id'=>User::where('email','inspector@reloop.vn')->first()->user_id])->assertUnprocessable();
        $this->postJson('/api/operations/trade-in/'.$t->request_id.'/status',['status'=>'WAREHOUSE_RECEIVED','note'=>'Kiem tra niem phong va dung may'])->assertOk();
        $this->inspectAndReject($t);$this->save($t,'RETURN');[$outgoing]=$this->create($t,'RETURN');
        $this->assertNotSame($incoming['carrier_code'],$outgoing['carrier_code']);$this->assertDatabaseCount('carrier_shipments',2);
        Http::assertSent(fn($r)=>str_ends_with($r->url(),'/create')&&str_contains($r['client_order_code'],'-R-')&&$r['from_name']==='KHO RELOOP TEST'&&$r['to_name']==='NGUOI BAN TEST'&&$r['cod_amount']===0);
        $this->postJson('/api/operations/trade-in/'.$t->request_id.'/status',['status'=>'RETURN_IN_TRANSIT','note'=>'Khong duoc bo qua GHN'])->assertUnprocessable();
        $this->hook($outgoing,'picked');$this->assertSame('RETURN_IN_TRANSIT',$t->fresh()->logistics_status);
        $this->hook($outgoing,'delivered');$count=CarrierEvent::count();$this->hook($outgoing,'delivered');$this->assertSame($count,CarrierEvent::count());
        $this->assertSame('RETURNED',$t->fresh()->logistics_status);$this->assertDatabaseHas('reverse_shipments',['request_id'=>$t->request_id,'status'=>'RETURNED']);
        $this->assertDatabaseHas('custody_records',['request_id'=>$t->request_id,'holder_type'=>'CUSTOMER','status'=>'RETURNED']);
        $this->assertDatabaseCount('acquisitions',0);$this->assertDatabaseCount('payouts',0);$this->assertDatabaseCount('payments',0);
    }
    public function test_dropoff_needs_no_inbound_shipment_but_can_return_via_ghn():void
    {
        $t=$this->trade('DROP_OFF');$this->admin();$this->postJson('/api/trade-in-shipping/'.$t->request_id.'/quote',$this->parcel)->assertUnprocessable();
        foreach(['IN_TRANSIT','WAREHOUSE_RECEIVED'] as $state)$this->postJson('/api/operations/trade-in/'.$t->request_id.'/status',['status'=>$state,'note'=>'Khach mang may den kho test'])->assertOk();
        $this->inspectAndReject($t);$this->save($t,'RETURN');[$s]=$this->create($t,'RETURN');$this->assertSame('RETURN',$s['direction']);$this->assertDatabaseCount('carrier_shipments',1);
    }
    public function test_addresses_quotes_and_creation_are_owned_versioned_and_role_restricted():void
    {
        $t=$this->trade();$this->save($t);$q=$this->quote($t);$this->buyer();
        $this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',['direction'=>'INBOUND','shipping_quote_id'=>$q['id'],'expected_fee'=>31000,'confirmed'=>true])->assertForbidden();
        $this->putJson('/api/trade-in-shipping/'.$t->request_id.'/address',['direction'=>'INBOUND','expected_version'=>0,'address'=>$this->address,'confirmed'=>true])->assertUnprocessable();
        $this->save($t);$this->admin();$input=['direction'=>'INBOUND','shipping_quote_id'=>$q['id'],'expected_fee'=>31000,'confirmed'=>true];$this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',$input)->assertUnprocessable();
        $q=$this->quote($t);ShippingQuote::find($q['id'])->update(['expires_at'=>now()->subSecond()]);$input['shipping_quote_id']=$q['id'];$this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',$input)->assertUnprocessable();
        $other=User::create(['full_name'=>'Other','email'=>'other-c2b-ship@example.invalid','password_hash'=>bcrypt('test'),'status'=>'ACTIVE']);Sanctum::actingAs($other);$this->getJson('/api/trade-in-shipping/'.$t->request_id)->assertForbidden();$this->assertDatabaseCount('carrier_shipments',0);
    }
    public function test_cancel_does_not_cancel_trade_and_new_attempt_keeps_old_history():void
    {
        $t=$this->trade();$this->save($t);[$s]=$this->create($t);$this->postJson('/api/admin/shipments/'.$s['id'].'/cancel',['confirmed'=>true])->assertOk()->assertJsonPath('data.status','CANCELLED');
        $this->assertSame('SUBMITTED',$t->fresh()->status);$this->save($t);[$next]=$this->create($t);$this->assertNotSame($s['id'],$next['id']);$this->assertEquals(2,$next['attempt']);$this->assertDatabaseCount('carrier_shipments',2);
    }
    public function test_unknown_creation_recovers_by_reference_and_never_resends_create():void
    {
        $t=$this->trade();$this->save($t);$q=$this->quote($t);$input=['direction'=>'INBOUND','shipping_quote_id'=>$q['id'],'expected_fee'=>31000,'confirmed'=>true];
        $this->lostCreateReply=true;
        $this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',$input)->assertUnprocessable();$s=CarrierShipment::firstOrFail();$this->assertSame('UNCERTAIN',$s->status);
        $this->postJson('/api/trade-in-shipping/'.$t->request_id.'/shipment',$input)->assertOk()->assertJsonPath('data.id',$s->id);
        $this->postJson('/api/admin/shipments/'.$s->id.'/sync')->assertOk()->assertJsonPath('data.carrier_code','C2BTEST1');$this->assertCount(1,$this->remote);
    }
    public function test_positive_cod_wrong_shop_or_wrong_reference_never_updates_custody_or_pays_seller():void
    {
        $t=$this->trade();$this->save($t);[$s]=$this->create($t);$code=$s['carrier_code'];$this->remote[$code]['status']='delivered';$this->remote[$code]['cod_amount']=100;
        $this->postJson('/api/admin/shipments/'.$s['id'].'/sync')->assertUnprocessable();$this->assertSame('PICKUP_SCHEDULED',$t->fresh()->logistics_status);
        $this->remote[$code]['cod_amount']=0;$this->remote[$code]['shop_id']=999;$this->postJson('/api/admin/shipments/'.$s['id'].'/sync')->assertUnprocessable();
        $this->remote[$code]['shop_id']=12345;$this->remote[$code]['client_order_code']='wrong';$this->postJson('/api/admin/shipments/'.$s['id'].'/sync')->assertUnprocessable();
        $this->assertDatabaseCount('payouts',0);$this->assertDatabaseCount('payments',0);$this->assertSame('PICKUP_SCHEDULED',$t->fresh()->logistics_status);
    }
    public function test_carrier_return_to_sender_is_not_customer_success_or_warehouse_acceptance():void
    {
        $t=$this->trade();$this->save($t);[$s]=$this->create($t);$this->hook($s,'picked');$this->hook($s,'returning');$this->hook($s,'returned');
        $this->assertSame('IN_TRANSIT',$t->fresh()->logistics_status);$this->assertDatabaseHas('carrier_shipments',['id'=>$s['id'],'status'=>'RETURNED']);
        $this->assertDatabaseMissing('custody_records',['request_id'=>$t->request_id,'holder_type'=>'WAREHOUSE']);$this->assertDatabaseCount('payouts',0);
    }
}
