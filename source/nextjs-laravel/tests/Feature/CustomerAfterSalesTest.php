<?php
namespace Tests\Feature;

use App\Models\{CarrierShipment,CustomerRefund,DeviceIdentifier,DevicePassport,DeviceUnit,Listing,Order,OrderItem,OrderFulfillment,OrderReturn,PassportVersion,Payment,ProductModel,User};
use App\Services\{GhnStagingGateway,OrderReturnService};
use Database\Seeders\InitMasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Cache,DB,Http,Mail};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAfterSalesTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\CompletesCustomerRefunds;
    private array $detail=[];
    private bool $loseReply=false;
    private int $creates=0;
    private array $address=['name'=>'Khách thử nghiệm','phone'=>'0901234567','province'=>'Hồ Chí Minh','ward'=>'Phường Sài Gòn','address'=>'12 Đường thử nghiệm','province_id'=>1000001,'ward_id'=>2000001];
    private array $parcel=['weight_g'=>700,'length_cm'=>30,'width_cm'=>20,'height_cm'=>10];
    protected function setUp():void
    {
        parent::setUp(); $this->seed(InitMasterDataSeeder::class); Mail::fake(); Cache::flush(); Http::preventStrayRequests();
        config(['shipping.mode'=>'ghn_staging','shipping.ghn_token'=>'isolated-staging-token','shipping.ghn_shop_id'=>12345,'shipping.ghn_webhook_secret'=>str_repeat('test-only-',5),
            'shipping.origin'=>['name'=>'Kho thử nghiệm','phone'=>'0901234567','province'=>'Hồ Chí Minh','ward'=>'Phường Sài Gòn','address'=>'12 Đường kho']]);
        Http::fake([GhnStagingGateway::BASE.'/*'=>function ($r) {
            $path=parse_url($r->url(),PHP_URL_PATH);
            if (str_ends_with($path,'/create')) {
                $this->creates++;
                $this->detail=['order_code'=>'RMATEST'.$this->creates,'shop_id'=>12345,'status'=>'ready_to_pick','cod_amount'=>0,'client_order_code'=>$r['client_order_code'],'updated_date'=>now()->toIso8601String()];
                if ($this->loseReply) { $this->loseReply=false; throw new ConnectionException('Response lost after remote acceptance'); }
                return Http::response(['code'=>200,'data'=>['order_code'=>$this->detail['order_code'],'total_fee'=>31000]]);
            }
            if (str_ends_with($path,'/cancel')) { $this->detail['status']='cancel'; $this->detail['client_order_code']=''; $this->detail['updated_date']=now()->toIso8601String(); return Http::response(['code'=>200,'data'=>[['result'=>true,'order_code'=>$this->detail['order_code']]]]); }
            $data=match($path) {
                '/shiip/public-api/v2/shop/all'=>['shops'=>[['_id'=>12345,'name'=>'Kho GHN test','phone'=>'0901234567','address'=>'Kho mẫu','status'=>1]]],
                '/shiip/public-api/v3/master-data/province/all'=>[['_id'=>1000001,'name'=>'Hồ Chí Minh','status'=>1]],
                '/shiip/public-api/v3/master-data/ward/all-by-province-id'=>[['_id'=>2000001,'name'=>'Phường Sài Gòn','status'=>1]],
                '/shiip/public-api/v2/shipping-order/preview'=>['total_fee'=>30000],
                '/shiip/public-api/v2/shipping-order/detail','/shiip/public-api/v2/shipping-order/detail-by-client-code'=>$this->detail,
                '/shiip/public-api/v2/a5/gen-token'=>['token'=>'private-staging-print-token'],
                default=>throw new \RuntimeException('Unexpected GHN request '.$path),
            }; return Http::response(['code'=>200,'data'=>$data]);
        }]);
        $this->actor();
    }
    private function actor(string $name='buyer'):User { $u=User::where('email',$name.'@reloop.vn')->firstOrFail(); Sanctum::actingAs($u); return $u; }
    private function purchase(string $status='DELIVERED', int $shipping=0):array
    {
        $unit=DeviceUnit::create(['model_id'=>ProductModel::firstOrFail()->model_id,'ownership_status'=>'CUSTOMER','physical_status'=>'SOLD']);
        $pass=DevicePassport::create(['device_unit_id'=>$unit->device_unit_id,'current_version'=>1,'status'=>'VERIFIED']);
        $version=PassportVersion::create(['passport_id'=>$pass->passport_id,'version_number'=>1,'snapshot_data'=>['grade_code'=>'GRADE_A']]);
        $listing=Listing::create(['device_unit_id'=>$unit->device_unit_id,'passport_version_id'=>$version->version_id,'title'=>'After sales fixture','price'=>9000000,'status'=>'SOLD']);
        $order=Order::create(['buyer_id'=>User::where('email','buyer@reloop.vn')->value('user_id'),'status'=>$status,'subtotal'=>9000000,'shipping_fee'=>$shipping,'shipping_discount'=>0,'total_amount'=>9000000+$shipping,'payment_method'=>'BANKING','contact_email'=>'after-sales@example.test']);
        OrderItem::create(['order_id'=>$order->order_id,'listing_id'=>$listing->listing_id,'passport_version_id'=>$version->version_id,'price_at_purchase'=>9000000,'unit_price'=>9000000,'product_name'=>$listing->title]);
        Payment::create(['order_id'=>$order->order_id,'total_amount'=>9000000+$shipping,'status'=>'PAID']); return [$order,$listing];
    }
    private function data(Order $o, Listing $l):array { return ['order_id'=>$o->order_id,'listing_id'=>$l->listing_id,'reason'=>'DAMAGED','description'=>'Thiết bị có lỗi màn hình sau khi nhận.','requested_resolution'=>'RETURN_REFUND']; }
    private function case(string $resolution='RETURN_REFUND',int $shipping=0):OrderReturn
    {
        [$o,$l]=$this->purchase('DELIVERED',$shipping); $c=app(OrderReturnService::class)->create($o->buyer_id,array_replace($this->data($o,$l),['requested_resolution'=>$resolution]),[]);
        return app(OrderReturnService::class)->review($c->return_id,$resolution==='RETURN_REFUND'?'APPROVE_RETURN':'REFUND_ONLY','Đã xem bằng chứng và xác minh yêu cầu.');
    }
    private function prepareShipment(OrderReturn $c):array
    {
        $this->actor(); $this->putJson('/api/return-shipping/'.$c->return_id.'/address',['address'=>$this->address,'expected_version'=>0,'confirmed'=>true])->assertOk();
        $this->actor('admin'); $q=$this->postJson('/api/return-shipping/'.$c->return_id.'/quote',$this->parcel)->assertOk()->json('data');
        return ['shipping_quote_id'=>$q['id'],'expected_fee'=>$q['fee'],'confirmed'=>true];
    }
    private function hook(array $s)
    {
        return $this->withHeader('X-GHN-Webhook-Secret',config('shipping.ghn_webhook_secret'))->postJson('/api/webhooks/shipping/ghn-staging',['ShopID'=>12345,'OrderCode'=>$s['carrier_code'],'ClientOrderCode'=>$s['partner_reference'],'Status'=>'delivered','CODAmount'=>999999999]);
    }
    public function test_return_eligibility_uses_delivery_and_deadline_not_just_payment():void
    {
        [$o,$l]=$this->purchase('PAID');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(OrderReturnService::class)->create($o->buyer_id,$this->data($o,$l),[]);
    }
    public function test_expired_delivery_cannot_be_refreshed_by_updating_the_order():void
    {
        [$o,$l]=$this->purchase(); $o->forceFill(['created_at'=>now()->subDays(16)])->save();
        $this->getJson('/api/buyer/orders')->assertOk()->assertJsonPath('data.0.return_policy.can_return',false);
        $this->expectException(\Illuminate\Validation\ValidationException::class); app(OrderReturnService::class)->create($o->buyer_id,$this->data($o,$l),[]);
    }
    public function test_ghn_contract_has_distinct_reverse_shipment_zero_cod_and_no_automatic_refund():void
    {
        $c=$this->case('RETURN_REFUND',30000); $input=$this->prepareShipment($c); $path='/api/return-shipping/'.$c->return_id.'/shipment';
        $s=$this->postJson($path,$input)->assertOk()->assertJsonPath('data.cod_amount',0)->json('data');
        $this->postJson($path,$input)->assertOk()->assertJsonPath('data.id',$s['id']); $this->assertSame(1,$this->creates);
        $this->assertNull(CarrierShipment::find($s['id'])->order_id); $this->assertStringStartsWith('RLTRMA-',$s['partner_reference']);
        Http::assertSent(fn($r)=>str_ends_with($r->url(),'/create')&&$r['from_name']===$this->address['name']&&$r['to_name']==='Kho thử nghiệm'&&$r['payment_type_id']===1&&$r['cod_amount']===0);
        $this->hook($s)->assertOk(); $this->assertSame('AWAITING_SHIPMENT',$c->fresh()->status);
        $this->postJson('/api/admin/returns/'.$c->return_id.'/status',['status'=>'RECEIVED','note'=>'Cannot invent a warehouse handover.'])->assertUnprocessable();
        $this->detail['status']='delivered'; $this->detail['updated_date']=now()->addSecond()->toIso8601String(); $this->hook($s)->assertOk(); $this->hook($s)->assertOk();
        $this->assertSame('WAREHOUSE_ARRIVED',$c->fresh()->status); $this->assertDatabaseCount('customer_refunds',0);
        $this->postJson('/api/admin/returns/'.$c->return_id.'/status',['status'=>'RECEIVED','note'=>'Warehouse checked sealed parcel receipt.'])->assertOk();
        $this->postJson('/api/admin/returns/'.$c->return_id.'/status',['status'=>'REFUND_PENDING','note'=>'Skipping serial check must be blocked.'])->assertUnprocessable();
        DeviceIdentifier::create(['device_unit_id'=>$c->listing->device_unit_id,'serial_number'=>'SERIAL-CORRECT']);
        $inspection=['serial_reference'=>'WRONG-SERIAL','accessories'=>'Đủ phụ kiện','condition'=>'Đúng tình trạng ghi nhận','result'=>'PASS','note'=>'Đã kiểm tra với máy đã bán.','confirmed'=>true];
        $this->postJson('/api/admin/returns/'.$c->return_id.'/inspection',$inspection)->assertUnprocessable(); $inspection['serial_reference']='SERIAL-CORRECT';
        $this->postJson('/api/admin/returns/'.$c->return_id.'/inspection',$inspection)->assertOk()->assertJsonPath('data.status','REFUND_PENDING')->assertJsonPath('data.shipping_refund_amount',30000);
        $this->assertSame('SOLD',$c->listing->fresh()->status); $this->completeCustomerRefund('return',$c->return_id,'TEST-RMA-FULL')->assertOk();
        $this->assertSame('REFUNDED',$c->fresh()->status); $this->assertSame('PENDING_INSPECTION',$c->listing->deviceUnit->fresh()->physical_status); $this->assertSame('SOLD',$c->listing->fresh()->status);
        $this->assertDatabaseHas('customer_refunds',['order_return_id'=>$c->return_id,'cash_amount'=>9030000,'status'=>'COMPLETED']);
    }
    public function test_timeout_recovers_by_reference_without_creating_second_parcel_and_cancel_must_be_confirmed():void
    {
        $c=$this->case(); $input=$this->prepareShipment($c); $this->loseReply=true;
        $this->postJson('/api/return-shipping/'.$c->return_id.'/shipment',$input)->assertUnprocessable();
        $s=CarrierShipment::where('order_return_id',$c->return_id)->firstOrFail(); $this->assertSame('UNCERTAIN',$s->status);
        $this->postJson('/api/return-shipping/'.$c->return_id.'/shipment',$input)->assertOk(); $this->assertSame(1,$this->creates);
        $this->postJson('/api/admin/shipments/'.$s->id.'/sync')->assertOk(); $this->actor();
        $this->postJson('/api/buyer/returns/'.$c->return_id.'/cancel')->assertUnprocessable(); $this->actor('admin');
        $this->postJson('/api/admin/shipments/'.$s->id.'/cancel',['confirmed'=>true])->assertOk()->assertJsonPath('data.status','CANCELLED');
        $this->actor(); $this->postJson('/api/buyer/returns/'.$c->return_id.'/cancel')->assertOk();
    }
    public function test_expired_quote_stale_address_and_shipping_deadline_are_enforced():void
    {
        $c=$this->case(); $input=$this->prepareShipment($c); $this->actor();
        $this->putJson('/api/return-shipping/'.$c->return_id.'/address',['address'=>$this->address,'expected_version'=>0,'confirmed'=>true])->assertUnprocessable();
        $this->putJson('/api/return-shipping/'.$c->return_id.'/address',['address'=>$this->address,'expected_version'=>1,'confirmed'=>true])->assertOk();
        $this->actor('admin'); $this->postJson('/api/return-shipping/'.$c->return_id.'/shipment',$input)->assertUnprocessable();
        $this->travel(7)->days(); $this->postJson('/api/return-shipping/'.$c->return_id.'/quote',$this->parcel)->assertUnprocessable();
        $this->postJson('/api/admin/returns/'.$c->return_id.'/extend',['note'=>'Carrier did not collect the parcel on time.'])->assertOk();
        $q=$this->postJson('/api/return-shipping/'.$c->return_id.'/quote',$this->parcel)->assertOk()->json('data'); $this->travel(11)->minutes();
        $this->postJson('/api/return-shipping/'.$c->return_id.'/shipment',['shipping_quote_id'=>$q['id'],'expected_fee'=>$q['fee'],'confirmed'=>true])->assertUnprocessable();
        $this->assertSame(0,$this->creates);
    }
    public function test_bank_beneficiary_is_encrypted_versioned_masked_and_locked_while_prepared():void
    {
        $c=$this->case('REFUND_ONLY'); $this->actor(); $base='/api/refunds/return/'.$c->return_id; $this->getJson($base)->assertOk();
        $input=['bank_bin'=>'970436','account_number'=>'123456789012','account_name'=>'NGUYEN VAN TEST','expected_version'=>0,'confirmed'=>true];
        $this->putJson($base.'/beneficiary',$input)->assertOk()->assertJsonPath('data.beneficiary.account_masked','****9012')->assertJsonMissingPath('data.beneficiary.account_number');
        $this->putJson($base.'/beneficiary',$input)->assertUnprocessable(); $this->assertStringNotContainsString('123456789012',DB::table('customer_refunds')->value('beneficiary'));
        $this->actor('inspector'); $this->getJson($base)->assertForbidden(); $this->actor('admin'); $this->getJson($base)->assertOk()->assertJsonMissingPath('data.beneficiary.account_number');
        $body=['cash_amount'=>9000000,'wallet_amount'=>0,'details_version'=>1,'confirmed'=>true];
        $this->postJson($base.'/prepare',array_replace($body,['cash_amount'=>1]))->assertUnprocessable();
        $prepared=$this->postJson($base.'/prepare',$body)->assertOk()->assertJsonPath('data.beneficiary.account_number','123456789012')->json('data'); $this->assertStringContainsString('123456789012',$prepared['qr_payload']);
        $this->actor(); $this->putJson($base.'/beneficiary',array_replace($input,['expected_version'=>1]))->assertUnprocessable(); $this->getJson($base)->assertJsonPath('data.preparation_token',null)->assertJsonPath('data.qr_payload',null);
        $this->actor('admin'); $this->postJson('/api/admin/returns/'.$c->return_id.'/status',['status'=>'REFUNDED','note'=>'Bypass preparation with a guessed reference','refund_reference'=>'BAD-REF'])->assertUnprocessable();
        $body=['preparation_token'=>$prepared['preparation_token'],'bank_reference'=>'TEST-REF-UNIQUE','note'=>'Verified completed transfer to the correct buyer.','confirmed'=>true];
        $this->postJson($base.'/complete',$body)->assertOk(); $this->postJson($base.'/complete',$body)->assertOk(); $this->assertDatabaseCount('customer_refunds',1);
    }
    public function test_same_bank_transaction_cannot_refund_two_cases_and_uncollected_cod_cannot_be_refunded():void
    {
        $a=$this->case('REFUND_ONLY'); $this->completeCustomerRefund('return',$a->return_id,'SAME-BANK-REF')->assertOk();
        $b=$this->case('REFUND_ONLY'); $this->completeCustomerRefund('return',$b->return_id,'SAME-BANK-REF')->assertUnprocessable();
        $this->assertSame('REFUND_PENDING',$b->fresh()->status);
        $b->order->payments()->update(['status'=>'PENDING']); CustomerRefund::where('order_return_id',$b->return_id)->update(['status'=>'READY']);
        $this->postJson('/api/refunds/return/'.$b->return_id.'/prepare',['cash_amount'=>9000000,'wallet_amount'=>0,'details_version'=>1,'confirmed'=>true])->assertUnprocessable();
    }
    public function test_evidence_request_blocks_approval_and_customer_can_supplement_then_refund_only():void
    {
        [$o,$l]=$this->purchase(); $c=app(OrderReturnService::class)->create($o->buyer_id,$this->data($o,$l),[]); $this->actor('admin');
        $this->postJson('/api/admin/returns/'.$c->return_id.'/requestEvidence',['note'=>'Please provide a photo of the device serial.'])->assertOk();
        $this->postJson('/api/admin/returns/'.$c->return_id.'/review',['decision'=>'REFUND_ONLY','note'=>'Cannot approve while evidence remains pending.'])->assertUnprocessable();
        $this->actor(); $image=\Illuminate\Http\UploadedFile::fake()->createWithContent('proof.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->post('/api/buyer/returns/'.$c->return_id.'/evidence',['note'=>'Here is the serial photo.','evidence_files'=>[$image]],['Accept'=>'application/json'])->assertOk()->assertJsonPath('data.evidence_request',null);
        $this->actor('admin'); $this->postJson('/api/admin/returns/'.$c->return_id.'/review',['decision'=>'REFUND_ONLY','note'=>'Evidence verified, no shipment required.'])->assertOk();
        $this->assertDatabaseCount('carrier_shipments',0); $this->assertDatabaseHas('after_sales_notifications',['order_id'=>$o->order_id,'status'=>'PREVIEW']); Mail::assertSent(\App\Mail\AfterSalesUpdateMail::class);
    }
    public function test_nonzero_cod_or_wrong_shop_never_updates_return_or_finances():void
    {
        $c=$this->case(); $input=$this->prepareShipment($c); $s=$this->postJson('/api/return-shipping/'.$c->return_id.'/shipment',$input)->assertOk()->json('data');
        $this->detail['cod_amount']=1; $this->detail['status']='delivered'; $this->hook($s)->assertUnprocessable(); $this->assertSame('AWAITING_SHIPMENT',$c->fresh()->status);
        $this->detail['cod_amount']=0; $this->detail['shop_id']=999; $this->hook($s)->assertUnprocessable(); $this->assertDatabaseCount('customer_refunds',0);
    }
    public function test_nonreceipt_needs_no_delivery_confirmation_before_money_can_be_prepared():void
    {
        [$o,$l]=$this->purchase('SHIPPED');
        $c=app(OrderReturnService::class)->create($o->buyer_id,array_replace($this->data($o,$l),['reason'=>'NOT_RECEIVED','requested_resolution'=>'REFUND_ONLY']),[]);
        $this->actor('admin'); $url='/api/admin/returns/'.$c->return_id.'/review';
        $body=['decision'=>'REFUND_ONLY','note'=>'Carrier investigation found delivery did not happen.'];
        $this->postJson($url,$body)->assertUnprocessable();
        $this->postJson($url,$body+['confirmed_no_delivery'=>true,'carrier_reference'=>'CARRIER-LOSS-VERIFIED'])->assertOk()->assertJsonPath('data.status','REFUND_PENDING');
        $this->assertDatabaseCount('carrier_shipments',0);
    }
    public function test_partial_returns_allocate_only_net_shipping_after_voucher_without_rounding_loss():void
    {
        [$a,$first]=$this->purchase('DELIVERED',30001); [$b,$second]=$this->purchase();
        $b->items()->first()->update(['order_id'=>$a->order_id]);
        $a->update(['subtotal'=>18000000,'shipping_discount'=>20001,'total_amount'=>18010000]); $a->payments()->update(['total_amount'=>18010000]);
        $cash=0; $fees=0;
        foreach ([$first,$second] as $l) {
            $c=app(OrderReturnService::class)->create($a->buyer_id,$this->data($a,$l),[]);
            $c=app(OrderReturnService::class)->review($c->return_id,'APPROVE_RETURN','Verified both purchased devices for return.');
            $cash+=(int)$c->refund_amount; $fees+=(int)$c->shipping_refund_amount;
        }
        $this->assertSame(10000,$fees); $this->assertSame(18010000,$cash);
    }
}
