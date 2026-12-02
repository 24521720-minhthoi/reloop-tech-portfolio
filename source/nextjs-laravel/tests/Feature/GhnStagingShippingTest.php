<?php

namespace Tests\Feature;

use App\Models\{CarrierEvent,CarrierShipment,DevicePassport,DeviceUnit,LearningAttempt,LearningReward,Listing,Order,PassportVersion,PaymentTransaction,ProductModel,ShippingQuote,User,WalletAccount};
use App\Services\GhnStagingGateway;
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Http,Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GhnStagingShippingTest extends TestCase
{
    use RefreshDatabase;
    private array $parcel=['weight_g'=>700,'length_cm'=>30,'width_cm'=>20,'height_cm'=>10,'confirmed'=>true];
    private array $detail=[];
    private bool $returnAccepted=false;
    private bool $loseReturnReply=false;
    private int $returnRequests=0;

    protected function setUp():void
    {
        parent::setUp();$this->seed(InitMasterDataSeeder::class);Mail::fake();Http::preventStrayRequests();
        config(['shipping.mode'=>'ghn_staging','shipping.ghn_token'=>'test-staging-token-only','shipping.ghn_shop_id'=>12345,'shipping.ghn_webhook_secret'=>str_repeat('test-hook-',5),
            'shipping.origin'=>['name'=>null,'phone'=>null,'province'=>null,'ward'=>null,'address'=>null]]);
        $this->detail=['order_code'=>'STAGE123','shop_id'=>12345,'status'=>'ready_to_pick','cod_amount'=>8931000,'is_cod_transferred'=>false,'updated_date'=>now()->toIso8601String()];
        Http::fake([GhnStagingGateway::BASE.'/*'=>function($request){
            $path=parse_url($request->url(),PHP_URL_PATH);
            if(str_ends_with($path,'/switch-status/return')) { $this->returnRequests++; if($this->loseReturnReply){$this->loseReturnReply=false;throw new ConnectionException('Unknown result, do not resend.');} if($this->returnAccepted)$this->detail['status']='return'; return Http::response(['code'=>200,'data'=>[['order_code'=>'STAGE123','result'=>$this->returnAccepted]]]); }
            $data=match($path){
                '/shiip/public-api/v2/shop/all'=>['shops'=>[['_id'=>12345,'name'=>'Kho GHN test','phone'=>'0901234567','address'=>'Kho thử nghiệm','status'=>1]]],
                '/shiip/public-api/v3/master-data/province/all'=>[['_id'=>1000001,'name'=>'Hồ Chí Minh','status'=>1]],
                '/shiip/public-api/v3/master-data/ward/all-by-province-id'=>[['_id'=>2000001,'name'=>'Phường Sài Gòn','status'=>1]],
                '/shiip/public-api/v2/shipping-order/preview'=>['order_code'=>'','total_fee'=>31000,'fee'=>['main_service'=>30000,'insurance'=>1000],'expected_delivery_time'=>now()->addDays(2)->toIso8601String()],
                '/shiip/public-api/v2/shipping-order/create'=>['order_code'=>'STAGE123','total_fee'=>33000],
                '/shiip/public-api/v2/shipping-order/detail','/shiip/public-api/v2/shipping-order/detail-by-client-code'=>$this->detail,
                '/shiip/public-api/v2/switch-status/cancel'=>[['order_code'=>'STAGE123','result'=>true]],
                '/shiip/public-api/v2/a5/gen-token'=>['token'=>'print-test-token-1234'],
                default=>throw new \RuntimeException('Unexpected GHN operation '.$path),
            };return Http::response(['code'=>200,'data'=>$data]);
        }]);
        $this->buyer();
    }
    private function buyer():User{$user=User::where('email','buyer@reloop.vn')->firstOrFail();Sanctum::actingAs($user);return $user;}
    private function admin():void{Sanctum::actingAs(User::where('email','admin@reloop.vn')->firstOrFail());}
    private function quote():array
    {
        $this->buyer();$unit=DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id,'ownership_status'=>'COMPANY','physical_status'=>'AVAILABLE']);
        $passport=DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);$version=PassportVersion::create(['passport_id'=>$passport->passport_id,'version_number'=>1,'snapshot_data'=>['grade_code'=>'GRADE_A']]);
        $listing=Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$version->version_id,'title'=>'GHN test phone','price'=>8900000,'status'=>'ACTIVE']);
        $this->postJson('/api/buyer/cart/add',['listing_id'=>$listing->listing_id])->assertSuccessful();$data=$this->checkoutDetails();
        $data['listing_ids']=[$listing->listing_id];$data['payment_method']='COD';$data['shipping_method']='CARRIER';
        $data['shipping_address']=array_replace($data['shipping_address'],['province'=>'Hồ Chí Minh','ward'=>'Phường Sài Gòn','province_id'=>1000001,'ward_id'=>2000001]);
        $quote=$this->postJson('/api/buyer/shipping/quotes',['listing_ids'=>$data['listing_ids'],'shipping_address'=>$data['shipping_address']])->assertOk()->json('data');
        $data['shipping_quote_id']=$quote['id'];return [$data,$quote,$listing];
    }
    private function shipment():array
    {
        [$data,$quote,$listing]=$this->quote();$order=$this->postJson('/api/buyer/checkout',$data)->assertCreated()->json('data');$this->admin();
        $shipment=$this->postJson('/api/admin/orders/'.$order['order_id'].'/shipment',$this->parcel)->assertOk()->json('data');
        $this->detail['client_order_code']=$shipment['partner_reference'];$this->detail['updated_date']=now()->addSecond()->toIso8601String();
        return [$order,$shipment,$listing];
    }
    private function hook(array $shipment,array $extra=[])
    {
        return $this->withHeader('X-GHN-Webhook-Secret',config('shipping.ghn_webhook_secret'))->postJson('/api/webhooks/shipping/ghn-staging',array_replace(['ShopID'=>12345,'OrderCode'=>'STAGE123','ClientOrderCode'=>$shipment['partner_reference'],'Status'=>'delivered','CODAmount'=>1],$extra));
    }

    public function test_staging_address_preview_and_checkout_use_server_fee_and_voucher():void
    {
        [$data,$quote]=$this->quote();$this->assertSame(31000,$quote['fee']);$this->assertDatabaseCount('carrier_shipments',0);
        $this->getJson('/api/buyer/shipping/addresses')->assertOk()->assertJsonPath('data.0.name','Hồ Chí Minh');
        $attempt=LearningAttempt::create(['user_id'=>$this->buyer()->user_id,'day'=>now()->toDateString(),'questions'=>[],'spun'=>true]);
        LearningReward::create(['user_id'=>$this->buyer()->user_id,'attempt_id'=>$attempt->id,'kind'=>'SHIPPING','amount'=>50000,'code'=>'GHN-SHIP','status'=>'ISSUED','expires_at'=>now()->addDay()]);
        $data['reward_code']='GHN-SHIP';$data['shipping_fee']=1;
        $benefits=$this->postJson('/api/buyer/checkout/benefits',$data)->assertOk()->assertJsonPath('data.shipping_discount',31000)->json('data');
        $data['expected_total']=$benefits['total_amount'];$order=$this->postJson('/api/buyer/checkout',$data)->assertCreated()->json('data');$this->assertSame(8900000,(int)$order['total_amount']);
        $this->assertSame($quote['id'],$order['shipping_quote_id']);
        $this->postJson('/api/buyer/checkout',$data)->assertCreated()->assertJsonPath('data.order_id',$order['order_id']);$this->assertDatabaseCount('orders',1);
        Http::assertSent(fn($r)=>str_ends_with(parse_url($r->url(),PHP_URL_PATH),'/preview')&&$r['is_new_to_address']===true&&$r['to_ward_name']==='Phường Sài Gòn'&&$r->hasHeader('Token','test-staging-token-only'));
        Http::assertNotSent(fn($r)=>str_ends_with($r->url(),'/create'));
        $this->assertStringNotContainsString('test-staging-token-only',json_encode($quote));
    }
    public function test_expiry_changed_address_shop_or_quote_owner_prevents_checkout():void
    {
        [$data,$quote,$listing]=$this->quote();$modified=$data;$modified['shipping_address']['ward_id']=2000002;$this->postJson('/api/buyer/checkout',$modified)->assertUnprocessable();
        config(['shipping.ghn_shop_id'=>54321]);$this->postJson('/api/buyer/checkout',$data)->assertUnprocessable();config(['shipping.ghn_shop_id'=>12345]);
        ShippingQuote::find($quote['id'])->update(['expires_at'=>now()->subSecond()]);$this->postJson('/api/buyer/checkout',$data)->assertUnprocessable();
        $this->assertSame('ACTIVE',$listing->fresh()->status);$this->assertDatabaseCount('orders',0);
    }
    public function test_admin_creates_once_and_uses_net_cod_shop_paid_shipping_and_staging_label():void
    {
        [$order,$shipment]=$this->shipment();$this->postJson('/api/admin/orders/'.$order['order_id'].'/shipment',$this->parcel)->assertOk()->assertJsonPath('data.id',$shipment['id']);
        $this->assertDatabaseCount('carrier_shipments',1);Http::assertSentCount(5);
        Http::assertSent(fn($r)=>str_ends_with($r->url(),'/create')&&$r['cod_amount']===8931000&&$r['payment_type_id']===1&&$r['client_order_code']===$shipment['partner_reference']&&$r['insurance_value']===5000000);
        $this->postJson('/api/shipping/shipments/'.$shipment['id'].'/label-url')->assertOk()->assertJsonPath('data.url',GhnStagingGateway::HOST.'/a5/public-api/printA5?token=print-test-token-1234');
        $this->assertSame('CONFIRMED',Order::find($order['order_id'])->status);
    }
    public function test_wallet_is_subtracted_from_cod_and_measured_fee_does_not_increase_customer_total():void
    {
        [$data]=$this->quote();WalletAccount::create(['user_id'=>$this->buyer()->user_id,'balance'=>10000]);$data['use_wallet']=true;
        $benefits=$this->postJson('/api/buyer/checkout/benefits',$data)->assertOk()->json('data');$this->assertSame(8921000,$benefits['total_amount']);
        $data['expected_total']=8921000;$data['expected_wallet_applied']=10000;$order=$this->postJson('/api/buyer/checkout',$data)->assertCreated()->json('data');$this->admin();
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/shipment',$this->parcel)->assertOk()->assertJsonPath('data.cod_amount',8921000)->assertJsonPath('data.actual_fee',33000);
        $this->assertSame(8921000,(int)Order::find($order['order_id'])->total_amount);
    }
    public function test_timeout_keeps_reference_and_recovers_without_a_second_create():void
    {
        [$data]=$this->quote();$order=$this->postJson('/api/buyer/checkout',$data)->assertCreated()->json('data');$this->admin();
        Http::fake([GhnStagingGateway::BASE.'/v2/shipping-order/create'=>fn()=>throw new ConnectionException('timeout')]);
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/shipment',$this->parcel)->assertUnprocessable();$shipment=CarrierShipment::firstOrFail();$this->assertSame('UNCERTAIN',$shipment->status);
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/shipment',$this->parcel)->assertOk()->assertJsonPath('data.id',$shipment->id);
        $this->detail['client_order_code']=$shipment->partner_reference;
        $this->postJson('/api/admin/shipments/'.$shipment->id.'/sync')->assertOk()->assertJsonPath('data.carrier_code','STAGE123');
        Http::assertSent(fn($r)=>str_contains($r->url(),'/detail-by-client-code')&&$r['client_order_code']===$shipment->partner_reference);
    }
    public function test_callback_requeries_api_ignores_claimed_status_and_is_idempotent():void
    {
        [$order,$shipment]=$this->shipment();$this->detail['status']='picked';
        $this->hook($shipment)->assertOk();$this->assertDatabaseHas('carrier_shipments',['id'=>$shipment['id'],'status'=>'PICKED_UP']);
        $this->getJson('/api/admin/orders/'.$order['order_id'].'/shipment')->assertOk()->assertJsonStructure(['data'=>['shipment'=>['webhook_received_at']]]);
        $this->assertNotNull(\Illuminate\Support\Facades\Cache::get('ghn-staging:webhook:'.$shipment['id']));
        $count=CarrierEvent::count();$this->hook($shipment)->assertOk();$this->assertSame($count,CarrierEvent::count());
        $this->assertDatabaseHas('payments',['order_id'=>$order['order_id'],'status'=>'PENDING']);
        $this->detail['status']='ready_to_pick';$this->detail['updated_date']=now()->subMinute()->toIso8601String();$this->hook($shipment)->assertOk();
        $this->assertDatabaseHas('carrier_shipments',['id'=>$shipment['id'],'status'=>'PICKED_UP']);
    }
    public function test_delivered_does_not_reconcile_cod_until_verified_transferred_and_exact_amount():void
    {
        [$order,$shipment]=$this->shipment();$this->detail['status']='delivered';$this->hook($shipment)->assertOk();
        $this->assertDatabaseHas('order_fulfillments',['order_id'=>$order['order_id'],'status'=>'DELIVERED']);$this->assertDatabaseHas('payments',['order_id'=>$order['order_id'],'status'=>'PENDING']);
        $this->detail['is_cod_transferred']=true;$this->detail['cod_transfer_date']=now()->addSecond()->toIso8601String();$this->detail['cod_amount']=1;$this->hook($shipment)->assertUnprocessable();
        $this->assertDatabaseHas('payments',['order_id'=>$order['order_id'],'status'=>'PENDING']);
        $this->detail['cod_amount']=8931000;$this->hook($shipment)->assertOk();$this->hook($shipment)->assertOk();
        $this->assertDatabaseHas('payments',['order_id'=>$order['order_id'],'status'=>'PAID']);$this->assertDatabaseCount('payment_transactions',1);
        $this->assertSame('GHN_STAGING_COD',PaymentTransaction::first()->provider);
    }
    public function test_auth_owner_shop_and_reference_are_required_and_no_simulation_for_ghn():void
    {
        [$order,$shipment]=$this->shipment();$this->withHeader('X-GHN-Webhook-Secret','wrong')->postJson('/api/webhooks/shipping/ghn-staging',[])->assertUnauthorized();
        $this->hook($shipment,['ShopID'=>12346])->assertForbidden();$this->hook($shipment,['OrderCode'=>'OTHER'])->assertStatus(409);
        $this->detail['shop_id']=999;$this->hook($shipment)->assertUnprocessable();$this->detail['shop_id']=12345;
        $this->postJson('/api/admin/shipments/'.$shipment['id'].'/simulate',['status_id'=>5])->assertUnprocessable();
        $this->buyer();$this->postJson('/api/admin/shipments/'.$shipment['id'].'/sync')->assertForbidden();
        $other=User::create(['full_name'=>'Other','email'=>'ghn-other@example.invalid','password_hash'=>bcrypt('test'),'status'=>'ACTIVE']);Sanctum::actingAs($other);
        $this->getJson('/api/buyer/orders/'.$order['order_id'].'/shipment')->assertForbidden();$this->postJson('/api/shipping/shipments/'.$shipment['id'].'/label-url')->assertForbidden();
    }
    public function test_cancel_waits_for_carrier_confirmation_before_releasing_stock():void
    {
        [$order,$shipment,$listing]=$this->shipment();$this->buyer();$this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();$this->admin();
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/cancellation/review',['decision'=>'APPROVE','note'=>'GHN staging cancellation review'])->assertUnprocessable();
        $this->detail['status']='cancel';$this->postJson('/api/admin/shipments/'.$shipment['id'].'/cancel',['confirmed'=>true])->assertOk()->assertJsonPath('data.status','CANCELLED');
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/cancellation/review',['decision'=>'APPROVE','note'=>'GHN staging cancellation confirmed'])->assertOk();$this->assertSame('ACTIVE',$listing->fresh()->status);
    }
    public function test_known_cancelled_ghn_code_can_have_empty_client_reference_but_active_order_cannot():void
    {
        [$order,$shipment]=$this->shipment();$this->detail['client_order_code']='';
        $this->hook($shipment,['ClientOrderCode'=>''])->assertUnprocessable();
        $this->detail['status']='cancel';$this->hook($shipment,['ClientOrderCode'=>''])->assertOk();
        $this->assertDatabaseHas('carrier_shipments',['id'=>$shipment['id'],'status'=>'CANCELLED']);
        $this->assertDatabaseHas('payments',['order_id'=>$order['order_id'],'status'=>'PENDING']);
    }
    public function test_missing_credentials_live_mode_production_and_unknown_operation_never_call_carrier():void
    {
        config(['shipping.ghn_token'=>null]);$this->getJson('/api/shipping/options')->assertJsonPath('data.ready',false);$this->postJson('/api/admin/shipping/check')->assertForbidden();
        $this->admin();$this->postJson('/api/admin/shipping/check')->assertUnprocessable();
        config(['shipping.ghn_token'=>'test-staging-token-only','shipping.mode'=>'ghn_live']);$this->getJson('/api/shipping/options')->assertJsonPath('data.ready',false);
        $this->app['env']='production';$this->assertFalse(app(GhnStagingGateway::class)->ready());Http::assertNothingSent();
    }
    public function test_scheduled_sync_reads_existing_staging_shipment_without_creating_another():void
    {
        [$order,$shipment]=$this->shipment();CarrierShipment::find($shipment['id'])->update(['synced_at'=>now()->subMinutes(3)]);$this->detail['status']='picked';
        $this->artisan('shipping:sync-ghn-staging')->assertSuccessful();
        $this->assertDatabaseHas('carrier_shipments',['id'=>$shipment['id'],'status'=>'PICKED_UP']);$this->assertDatabaseCount('carrier_shipments',1);
        $this->assertCount(1,Http::recorded(fn($r)=>str_ends_with($r->url(),'/create')));
    }
    public function test_sender_new_address_is_snapshotted_and_credential_rotation_keeps_known_order_syncable():void
    {
        config(['shipping.origin'=>['name'=>'Kho thu nghiem','phone'=>'0901234567','province'=>'Hồ Chí Minh','ward'=>'Phường Sài Gòn','address'=>'12 duong thu nghiem']]);
        [$order,$shipment]=$this->shipment();
        Http::assertSent(fn($r)=>str_ends_with($r->url(),'/create')&&$r['is_new_from_address']===true&&$r['is_new_return_address']===true&&$r['from_ward_name']==='Phường Sài Gòn');
        config(['shipping.ghn_token'=>'rotated-test-staging-token']);$this->detail['status']='picked';
        $this->postJson('/api/admin/shipments/'.$shipment['id'].'/sync')->assertOk()->assertJsonPath('data.status','PICKED_UP');
        config(['shipping.ghn_shop_id'=>999]);$this->postJson('/api/admin/shipments/'.$shipment['id'].'/sync')->assertUnprocessable();
    }
    public function test_shipped_cancellation_return_checks_each_ghn_result_and_waits_for_verified_return():void
    {
        [$order,$s]=$this->shipment();
        $this->detail['status']='storing'; $this->detail['updated_date']=now()->toIso8601String();
        $this->postJson('/api/admin/shipments/'.$s['id'].'/sync')->assertOk();
        $path='/api/admin/shipments/'.$s['id'].'/request-return';
        $this->postJson($path,['confirmed'=>true])->assertUnprocessable();
        $this->buyer(); $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();
        $this->postJson($path,['confirmed'=>true])->assertForbidden(); $this->admin();
        $this->postJson($path,['confirmed'=>true])->assertUnprocessable();
        $this->assertDatabaseHas('orders',['order_id'=>$order['order_id'],'status'=>'CONFIRMED']);
        $this->returnAccepted=true; $this->postJson($path,['confirmed'=>true])->assertOk()->assertJsonPath('data.status','RETURNING');
        $review='/api/admin/orders/'.$order['order_id'].'/cancellation/review';
        $body=['decision'=>'APPROVE','note'=>'Carrier verified returned parcel.','carrier_confirmed'=>true,'carrier_reference'=>'GHN-RETURN-TEST'];
        $this->postJson($review,$body)->assertUnprocessable();
        $this->detail['status']='returned'; $this->postJson('/api/admin/shipments/'.$s['id'].'/sync')->assertOk();
        $this->postJson($review,$body)->assertOk()->assertJsonPath('data.return_status','RETURNING');
        $this->assertDatabaseHas('order_cancellations',['order_id'=>$order['order_id'],'refund_status'=>'NOT_REQUIRED']);
    }

    public function test_uncertain_carrier_return_is_not_resent_or_rejected_while_delivery_outcome_is_unknown():void
    {
        [$order,$s]=$this->shipment(); $this->detail['status']='storing'; $this->detail['updated_date']=now()->toIso8601String();
        $this->buyer(); $this->postJson('/api/buyer/orders/'.$order['order_id'].'/cancel',['reason'=>'CHANGE_MIND','confirmed'=>true])->assertOk();
        $this->admin(); $this->loseReturnReply=true; $path='/api/admin/shipments/'.$s['id'].'/request-return';
        $this->postJson($path,['confirmed'=>true])->assertUnprocessable();
        $this->postJson($path,['confirmed'=>true])->assertUnprocessable(); $this->assertSame(1,$this->returnRequests);
        $this->postJson('/api/admin/orders/'.$order['order_id'].'/cancellation/review',['decision'=>'REJECT','note'=>'Must not reject while carrier request is uncertain.'])->assertUnprocessable();
        $this->assertDatabaseHas('carrier_shipments',['id'=>$s['id'],'operation'=>'RETURN_REQUESTED']);
        $this->assertDatabaseHas('order_cancellations',['order_id'=>$order['order_id'],'status'=>'REQUESTED']);
    }

}
