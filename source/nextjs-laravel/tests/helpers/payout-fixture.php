<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment(['local','testing'])) throw new RuntimeException('Local/testing only.');
$path=base_path('storage/logs/checkout-fixture.json');if (!is_file($path)) exit;
$record=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$buyer=$record['users']['buyer'];
if ($buyer['email'] !== 'checkout-buyer-'.$record['suffix'].'@example.invalid' || !App\Models\User::whereKey($buyer['user_id'])->where('email',$buyer['email'])->exists()) throw new RuntimeException('Unexpected test identity');
if (($argv[1] ?? '') === 'create') {
    $trade=Illuminate\Support\Facades\DB::transaction(function () use ($buyer,$record) {
        $trade=App\Models\TradeInRequest::create(['user_id'=>$buyer['user_id'],'model_id'=>App\Models\ProductModel::firstOrFail()->model_id,'status'=>'VALUATED','logistics_status'=>'FINAL_QUOTE_PENDING','preliminary_price'=>8000000,'tracking_code'=>'RLT-PAYOUT-TEST-'.$record['suffix'],'delivery_method'=>'DROP_OFF']);
        $inspection=App\Models\Inspection::create(['request_id'=>$trade->request_id,'inspector_id'=>App\Models\User::where('email','inspector@reloop.vn')->firstOrFail()->user_id,'status'=>'COMPLETED']);
        App\Models\Valuation::create(['inspection_id'=>$inspection->inspection_id,'final_price'=>8000000,'status'=>'PENDING','expired_at'=>now()->addDay()]);return $trade;
    });
    $record['payout_trade_id']=$trade->request_id;file_put_contents($path,json_encode($record));echo "Created isolated C2B payout offer.\n";exit;
}
if (($argv[1] ?? '') !== 'cleanup') throw new RuntimeException('Unknown action');
if (empty($record['payout_trade_id'])) exit;
$trade=App\Models\TradeInRequest::whereKey($record['payout_trade_id'])->where('user_id',$buyer['user_id'])->where('tracking_code','RLT-PAYOUT-TEST-'.$record['suffix'])->first();if (!$trade) throw new RuntimeException('Unexpected trade fixture');
Illuminate\Support\Facades\DB::transaction(function () use ($trade) {
    $inspections=$trade->inspections()->pluck('inspection_id');$quotes=App\Models\Valuation::whereIn('inspection_id',$inspections)->pluck('valuation_id');
    $acquisitions=App\Models\Acquisition::whereIn('valuation_id',$quotes)->pluck('acquisition_id');
    $payouts=App\Models\Payout::whereIn('acquisition_id',$acquisitions)->get();$devices=$payouts->pluck('device_unit_id')->filter()->all();
    Illuminate\Support\Facades\DB::table('trade_in_payout_events')->where('request_id',$trade->request_id)->delete();
    App\Models\Payout::whereIn('acquisition_id',$acquisitions)->delete();App\Models\Acquisition::whereIn('acquisition_id',$acquisitions)->delete();
    App\Models\QuoteDecision::whereIn('valuation_id',$quotes)->delete();App\Models\Valuation::whereIn('valuation_id',$quotes)->delete();
    App\Models\TestResult::whereIn('inspection_id',$inspections)->delete();App\Models\GradeAssessment::whereIn('inspection_id',$inspections)->delete();App\Models\Inspection::whereIn('inspection_id',$inspections)->delete();
    Illuminate\Support\Facades\DB::table('inspection_chat_presence')->where('request_id',$trade->request_id)->delete();App\Models\InspectionChatMessage::where('request_id',$trade->request_id)->delete();
    App\Models\TradeInTracking::where('request_id',$trade->request_id)->delete();$trade->delete();
    App\Models\CustodyRecord::whereIn('device_unit_id',$devices)->delete();App\Models\LifecycleCycle::whereIn('device_unit_id',$devices)->delete();App\Models\DeviceIdentifier::whereIn('device_unit_id',$devices)->delete();
    $passports=App\Models\DevicePassport::whereIn('device_unit_id',$devices)->pluck('passport_id');App\Models\PassportVersion::whereIn('passport_id',$passports)->delete();App\Models\DevicePassport::whereIn('passport_id',$passports)->delete();App\Models\DeviceUnit::whereIn('device_unit_id',$devices)->delete();
});
echo "Removed isolated C2B payout offer and inventory.\n";
