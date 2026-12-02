<?php
// Use only the existing tagged checkout fixture. Never change credentials or shipping mode here.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment(['local','testing'])||config('shipping.mode')!=='ghn_staging')throw new RuntimeException('GHN staging only.');
$file=base_path('storage/logs/checkout-fixture.json');$record=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
$buyer=App\Models\User::whereKey($record['users']['buyer']['user_id'])->where('email','checkout-buyer-'.$record['suffix'].'@example.invalid')->firstOrFail();
$gateway=app(App\Services\GhnStagingGateway::class);$shop=$gateway->shop(true);
if(($argv[1]??'')==='inspect'){
    foreach(App\Models\Order::where('buyer_id',$buyer->user_id)->get() as $order){$shipment=App\Models\CarrierShipment::where('order_id',$order->order_id)->first();if(!$shipment)continue;
        $raw=$gateway->request('GET','/v2/shipping-order/detail',['order_code'=>$shipment->carrier_code]);
        echo json_encode(['local_status'=>$shipment->status,'remote_status'=>$raw['status']??null,'local_cod'=>$shipment->cod_amount,'remote_cod'=>$raw['cod_amount']??null,'shop_match'=>(int)($raw['shop_id']??0)===(int)config('shipping.ghn_shop_id'),'reference_match'=>($raw['client_order_code']??'')===$shipment->partner_reference,'remote_reference'=>$raw['client_order_code']??null,'local_reference'=>$shipment->partner_reference],JSON_UNESCAPED_UNICODE)."\n";
    }exit;
}
if(($argv[1]??'')==='reconcile-cancelled'){
    foreach(App\Models\Order::where('buyer_id',$buyer->user_id)->get() as $order){$shipment=App\Models\CarrierShipment::where('order_id',$order->order_id)->first();if(!$shipment)continue;
        $shipment=app(App\Services\CarrierShippingService::class)->sync($shipment);
        if($shipment->status!=='CANCELLED')throw new RuntimeException('External staging shipment is not cancelled; keep fixture.');
    }echo "Confirmed cancellation of tagged GHN staging shipment.\n";exit;
}
if(($argv[1]??'')!=='prepare')throw new RuntimeException('Unknown action.');
$provinces=collect($gateway->addresses());$province=$provinces->firstWhere('name','Hồ Chí Minh')??$provinces->first();
$wards=collect($gateway->addresses($province['id']));$ward=$wards->firstWhere('name','Phường Sài Gòn')??$wards->first();
if(!$ward||empty($shop['phone']))throw new RuntimeException('No staging warehouse contact or destination catalog.');
$record['ghn_address']=['name'=>'KHACH THU NGHIEM RELOOP','phone'=>$shop['phone'],'province'=>$province['name'],'province_id'=>$province['id'],'ward'=>$ward['name'],'ward_id'=>$ward['id'],'address'=>'12 Nguyễn Huệ - ĐƠN THỬ NGHIỆM STAGING'];
file_put_contents($file,json_encode($record,JSON_UNESCAPED_UNICODE));
echo "Verified GHN staging shop and new address catalog; prepared tagged test destination using the shop contact. No shipment created.\n";
