<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment(['local','testing'])||config('shipping.mode')!=='ghn_staging')throw new RuntimeException('GHN staging only.');
$path=base_path('storage/logs/checkout-fixture.json');$record=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
$buyer=App\Models\User::whereKey($record['users']['buyer']['user_id'])->where('email','checkout-buyer-'.$record['suffix'].'@example.invalid')->firstOrFail();
if(($argv[1]??'')==='create'){
    $t=app(App\Services\BuyerService::class)->createTradeInRequest($buyer->user_id,['model_id'=>App\Models\ProductModel::firstOrFail()->model_id,'delivery_method'=>'DOOR_TO_DOOR_PICKUP','pickup_contact_name'=>'C2B STAGING TEST','pickup_contact_phone'=>$record['ghn_address']['phone']]);
    $t->update(['tracking_code'=>'RLT-C2B-TEST-'.$record['suffix']]);$record['c2b_trade_id']=$t->request_id;file_put_contents($path,json_encode($record));echo "Created tagged inbound C2B fixture. The separate payout fixture represents an already inspected test device.\n";exit;
}
if(($argv[1]??'')==='check'){
    $count=App\Models\CarrierShipment::whereIn('trade_request_id',array_filter([$record['c2b_trade_id']??null,$record['payout_trade_id']??null]))->count();
    echo json_encode(['shipments'=>$count,'payouts'=>App\Models\Payout::whereHas('acquisition.valuation.inspection',fn($q)=>$q->whereIn('request_id',array_filter([$record['c2b_trade_id']??null,$record['payout_trade_id']??null])))->count()])."\n";exit;
}
if(($argv[1]??'')!=='cleanup')throw new RuntimeException('Unknown action');
$ids=array_filter([$record['c2b_trade_id']??null,$record['payout_trade_id']??null]);
if(App\Models\CarrierShipment::whereIn('trade_request_id',$ids)->where('status','!=','CANCELLED')->exists())throw new RuntimeException('Keep fixture until all staging shipments are confirmed cancelled.');
if(!empty($record['c2b_trade_id'])){
    $trade=App\Models\TradeInRequest::whereKey($record['c2b_trade_id'])->where('user_id',$buyer->user_id)->where('tracking_code','RLT-C2B-TEST-'.$record['suffix'])->firstOrFail();$trade->delete();
}
echo "Removed tagged inbound C2B fixture; all its staging shipments were cancelled.\n";
