<?php
// Read-only diagnostic: preview computes fees but does not create an order.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment(['local','testing'])||config('shipping.mode')!=='ghn_staging')throw new RuntimeException('Staging only.');
$gateway=app(App\Services\GhnStagingGateway::class);$shop=$gateway->shop();
$shops=$gateway->request('GET','/v2/shop/all',['offset'=>0,'limit'=>100]);$raw=collect($shops['shops'])->firstWhere('_id',(int)config('shipping.ghn_shop_id'));
echo json_encode(['warehouse'=>['address_v2_present'=>filled($raw['address_v2']??null),'is_new_address'=>$raw['is_new_address']??null,'province_id_v2'=>$raw['province_id_v2']??null,'ward_id_v2'=>$raw['ward_id_v2']??null,'address_present'=>filled($raw['address']??null),'name_present'=>filled($raw['name']??null),'phone_present'=>filled($raw['phone']??null),'province_id'=>$raw['province_id']??null,'district_id'=>$raw['district_id']??null,'ward_code'=>$raw['ward_code']??null,'keys'=>array_keys($raw)]],JSON_UNESCAPED_UNICODE)."\n";
$province=collect($gateway->addresses())->firstWhere('name','Hồ Chí Minh');$ward=collect($gateway->addresses($province['id']))->firstWhere('name','Phường Sài Gòn');
$payload=$gateway->payload(['name'=>'KHACH THU NGHIEM RELOOP','phone'=>$shop['phone'],'province'=>$province['name'],'ward'=>$ward['name'],'address'=>'12 Nguyễn Huệ - STAGING'],['weight_g'=>500,'length_cm'=>35,'width_cm'=>25,'height_cm'=>10],[['name'=>'Thiet bi thu nghiem','code'=>'TEST-PREVIEW-ONLY','quantity'=>1,'price'=>8900000]],8900000);
$response=Illuminate\Support\Facades\Http::acceptJson()->withoutRedirecting()->timeout(20)->withHeaders(['Token'=>config('shipping.ghn_token'),'ShopId'=>(string)config('shipping.ghn_shop_id')])->post(App\Services\GhnStagingGateway::BASE.'/v2/shipping-order/preview',$payload);
$message=str_replace([(string)config('shipping.ghn_token'),$shop['phone']],['[secret]','[contact]'],(string)$response->json('message'));
echo json_encode(['http_status'=>$response->status(),'code'=>$response->json('code'),'message'=>$message,'code_message'=>$response->json('code_message'),'data_keys'=>is_array($response->json('data'))?array_keys($response->json('data')):null],JSON_UNESCAPED_UNICODE)."\n";
