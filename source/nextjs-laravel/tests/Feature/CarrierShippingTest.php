<?php
namespace Tests\Feature;

use App\Models\{CarrierShipment,DevicePassport,DeviceUnit,Listing,Order,PassportVersion,PaymentTransaction,ProductModel,ShippingQuote,User};
use App\Services\{CarrierShippingService,GhtkStagingGateway};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Http,Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CarrierShippingTest extends TestCase
{
    use RefreshDatabase;
    private array $parcel=['weight_g'=>500,'length_cm'=>25,'width_cm'=>20,'height_cm'=>10,'confirmed'=>true];
    protected function setUp():void{parent::setUp();$this->seed(InitMasterDataSeeder::class);config(['shipping.mode'=>'demo']);Mail::fake();Http::preventStrayRequests();$this->buyer();}
    private function buyer():User{$u=User::where('email','buyer@reloop.vn')->firstOrFail();Sanctum::actingAs($u);return $u;}
    private function admin():User{$u=User::where('email','admin@reloop.vn')->firstOrFail();Sanctum::actingAs($u);return $u;}
    private function listing():Listing{
        $unit=DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id,'ownership_status'=>'COMPANY','physical_status'=>'AVAILABLE']);$p=DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);$v=PassportVersion::create(['passport_id'=>$p->passport_id,'version_number'=>1,'snapshot_data'=>['grade_code'=>'GRADE_A']]);return Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$v->version_id,'title'=>'Máy kiểm thử vận chuyển','price'=>8900000,'status'=>'ACTIVE']);
    }
    private function quote():array{
        $this->buyer();$l=$this->listing();$this->postJson('/api/buyer/cart/add',['listing_id'=>$l->listing_id])->assertSuccessful();$d=$this->checkoutDetails();$d['listing_ids']=[$l->listing_id];
        $q=$this->postJson('/api/buyer/shipping/quotes',['listing_ids'=>$d['listing_ids'],'shipping_address'=>$d['shipping_address']])->assertOk()->json('data');
        return [$q,array_replace($d,['shipping_method'=>'CARRIER','shipping_quote_id'=>$q['id'],'payment_method'=>'COD']),$l];
    }
    private function order():array{[$q,$d,$l]=$this->quote();$o=$this->postJson('/api/buyer/checkout',$d)->assertCreated()->json('data');return [$o,$l,$q];}
    private function shipment(array $o):array{$this->admin();return $this->postJson('/api/admin/orders/'.$o['order_id'].'/shipment',$this->parcel)->assertOk()->json('data');}
    private function staging():void{config(['shipping.mode'=>'ghtk_staging','shipping.ghtk_token'=>'test-carrier-secret','shipping.ghtk_partner'=>'TESTSHOP','shipping.webhook_secret'=>'test-hook-secret','shipping.origin'=>['name'=>'Kho thử','phone'=>'0901234567','province'=>'Hà Nội','ward'=>'Ba Đình','address'=>'12 đường thử nghiệm']]);}

    public function test_quote_is_owned_expires_and_checkout_never_trusts_client_fee():void{
        [$q,$d,$l]=$this->quote();$d['shipping_fee']=1;$r=$this->postJson('/api/buyer/checkout',$d)->assertCreated();$this->assertSame($q['fee'],(int)$r->json('data.shipping_fee'));$this->assertSame($q['id'],$r->json('data.shipping_quote_id'));
        $this->postJson('/api/buyer/checkout',$d)->assertCreated()->assertJsonPath('data.order_id',$r->json('data.order_id'));$this->assertDatabaseCount('orders',1);Http::assertNothingSent();
    }
    public function test_stale_address_price_or_expired_quote_cannot_place_an_order():void{
        foreach(['address','price','expired'] as $case){[$q,$d,$l]=$this->quote();if($case==='address')$d['shipping_address']['address']='Địa chỉ đã thay đổi';if($case==='price')$l->update(['price'=>8800000]);if($case==='expired')ShippingQuote::find($q['id'])->update(['expires_at'=>now()->subMinute()]);$this->postJson('/api/buyer/checkout',$d)->assertUnprocessable();$this->assertSame('ACTIVE',$l->fresh()->status);}$this->assertDatabaseCount('orders',0);
    }
    public function test_demo_full_delivery_distinguishes_delivered_from_cod_reconciliation():void{
        [$o,$l]=$this->order();$s=$this->shipment($o);$url='/api/admin/shipments/'.$s['id'].'/simulate';$this->postJson('/api/admin/orders/'.$o['order_id'].'/shipment',$this->parcel)->assertJsonPath('data.id',$s['id']);$this->assertDatabaseCount('carrier_shipments',1);
        foreach([2,3,4,5] as $code)$this->postJson($url,['status_id'=>$code])->assertOk();
        $this->assertDatabaseHas('payments',['order_id'=>$o['order_id'],'status'=>'PENDING']);$this->assertDatabaseHas('order_fulfillments',['order_id'=>$o['order_id'],'status'=>'DELIVERED']);$this->assertSame('SOLD',$l->fresh()->status);
        $this->postJson($url,['status_id'=>6])->assertOk()->assertJsonPath('data.status','RECONCILED');$this->assertDatabaseHas('payments',['order_id'=>$o['order_id'],'status'=>'PAID']);$this->assertDatabaseHas('payment_transactions',['provider'=>'COD_TEST','amount'=>$o['total_amount']]);
        $this->postJson($url,['status_id'=>6])->assertUnprocessable();$this->assertDatabaseCount('payment_transactions',1);Http::assertNothingSent();
    }
    public function test_active_carrier_blocks_instant_cancellation_and_manual_fulfillment_until_carrier_confirms():void{
        [$o,$l]=$this->order();$s=$this->shipment($o);$this->buyer();$this->postJson('/api/buyer/orders/'.$o['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertSuccessful()->assertJsonPath('data.status','REQUESTED');$this->assertSame('RESERVED',$l->fresh()->status);
        $this->admin();$review=['decision'=>'APPROVE','note'=>'Đối chiếu vận đơn thử nghiệm'];$this->postJson('/api/admin/orders/'.$o['order_id'].'/cancellation/review',$review)->assertUnprocessable();
        $this->postJson('/api/admin/shipments/'.$s['id'].'/cancel',['confirmed'=>true])->assertOk()->assertJsonPath('data.status','CANCELLED');
        $this->postJson('/api/admin/orders/'.$o['order_id'].'/cancellation/review',$review)->assertOk();$this->assertSame('ACTIVE',$l->fresh()->status);
    }
    public function test_label_and_shipment_are_private_and_buyers_cannot_simulate():void{
        [$o]=$this->order();$s=$this->shipment($o);$this->buyer();$this->postJson('/api/admin/shipments/'.$s['id'].'/simulate',['status_id'=>2])->assertForbidden();$this->get('/api/shipping/shipments/'.$s['id'].'/label')->assertOk()->assertSee('MÔ PHỎNG NỘI BỘ',false);
        $other=User::create(['full_name'=>'Khách khác','email'=>'shipping-other@example.invalid','password_hash'=>bcrypt('test-password'),'status'=>'ACTIVE']);Sanctum::actingAs($other);$this->get('/api/shipping/shipments/'.$s['id'].'/label')->assertForbidden();$this->getJson('/api/buyer/orders/'.$o['order_id'].'/shipment')->assertForbidden();
    }
    public function test_staging_only_uses_staging_host_keeps_secret_server_side_and_checks_delivery_support():void{
        $this->staging();$captured=[];
        Http::fake([GhtkStagingGateway::BASE.'/*'=>function($r)use(&$captured){$captured[]=$r;return Http::response(['success'=>true,'fee'=>['fee'=>30000,'insurance_fee'=>1000,'delivery'=>true,'extFees'=>[['amount'=>5000]]]]);}]);
        [$q]=$this->quote();$this->assertSame(31000,$q['fee']);$this->assertTrue($captured[0]->hasHeader('Token','test-carrier-secret'));$this->assertStringStartsWith(GhtkStagingGateway::BASE,$captured[0]->url());$this->assertStringNotContainsString('test-carrier-secret',json_encode($q));
        config(['shipping.ghtk_token'=>null]);$this->getJson('/api/shipping/options')->assertJsonPath('data.ready',false);
    }
    public function test_failed_or_unknown_create_is_not_retried_and_sync_recovers_by_reference():void{
        [$o]=$this->order();$this->staging();$order=Order::find($o['order_id']);ShippingQuote::find($order->shipping_quote_id)->update(['mode'=>'ghtk_staging']);$this->admin();$calls=0;
        Http::fake([GhtkStagingGateway::BASE.'/*'=>function($r)use(&$calls){$calls++;throw new ConnectionException('Test connection failure');}]);
        $this->postJson('/api/admin/orders/'.$o['order_id'].'/shipment',$this->parcel)->assertUnprocessable();$s=CarrierShipment::firstOrFail();$this->assertSame('UNCERTAIN',$s->status);
        $this->postJson('/api/admin/orders/'.$o['order_id'].'/shipment',$this->parcel)->assertOk()->assertJsonPath('data.id',$s->id);$this->assertSame(1,$calls);
        $this->assertDatabaseCount('carrier_shipments',1);
    }
    public function test_stale_callbacks_and_shipper_advisories_cannot_rewind_or_mark_payments_paid():void{
        [$o]=$this->order();$s=CarrierShipment::find($this->shipment($o)['id']);$svc=app(CarrierShippingService::class);$now=now();
        $svc->apply($s,4,$now->toIso8601String(),'SYNC',$s->cod_amount,'Đang giao');$svc->apply($s,45,$now->toIso8601String(),'SYNC',$s->cod_amount,'Shipper báo giao');$this->assertSame('DELIVERING',$s->fresh()->status);
        $svc->apply($s,2,$now->copy()->subMinute()->toIso8601String(),'SYNC',$s->cod_amount,'Callback cũ');$this->assertSame('DELIVERING',$s->fresh()->status);
        $svc->apply($s,6,$now->copy()->addSecond()->toIso8601String(),'SYNC',1,'Sai số tiền');$this->assertDatabaseHas('payments',['order_id'=>$o['order_id'],'status'=>'PENDING']);$this->assertNotNull($s->fresh()->last_error);
    }
    public function test_test_carrier_is_disabled_in_production_and_webhook_requires_secret():void{
        $this->postJson('/api/webhooks/shipping/ghtk-staging',[])->assertForbidden();$this->app['env']='production';$this->getJson('/api/shipping/options')->assertJsonPath('data.enabled',false);$this->postJson('/api/admin/shipping/check')->assertForbidden();
    }
}
