<?php
// Synthetic, tagged local orders. No SePay callback and no bank transfer is made.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment(['local','testing'])||config('shipping.mode')!=='ghn_staging') throw new RuntimeException('Local GHN staging only.');
$file=base_path('storage/logs/checkout-fixture.json'); $record=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
$buyer=App\Models\User::whereKey($record['users']['buyer']['user_id'])->where('email','checkout-buyer-'.$record['suffix'].'@example.invalid')->firstOrFail();
if (($argv[1]??'')==='create') {
    if (!empty($record['after_sales'])) throw new RuntimeException('After-sales fixture already exists.');
    $record['after_sales']=Illuminate\Support\Facades\DB::transaction(function () use ($record,$buyer) {
        $cases=[];
        foreach (['qr'=>'RETURN_REFUND','cod'=>'REFUND_ONLY'] as $name=>$resolution) {
            $l=App\Models\Listing::whereKey($record['listings'][$name])->where('title','like','Checkout test iPhone '.$record['suffix'].'%')->firstOrFail();
            $l->update(['status'=>'SOLD']); $l->deviceUnit->update(['ownership_status'=>'CUSTOMER','physical_status'=>'SOLD']);
            $o=App\Models\Order::create(['buyer_id'=>$buyer->user_id,'subtotal'=>8900000,'shipping_fee'=>30000,'total_amount'=>8930000,'payment_method'=>'BANKING','status'=>'DELIVERED','contact_email'=>$buyer->email,'snapshot_data'=>['origin'=>'AFTER_SALES_TEST','synthetic_payment'=>true]]);
            App\Models\OrderItem::create(['order_id'=>$o->order_id,'listing_id'=>$l->listing_id,'passport_version_id'=>$l->passport_version_id,'unit_price'=>8900000,'price_at_purchase'=>8900000,'product_name'=>$l->title]);
            App\Models\Payment::create(['order_id'=>$o->order_id,'total_amount'=>8930000,'status'=>'PAID']);
            App\Models\OrderFulfillment::create(['order_id'=>$o->order_id,'status'=>'DELIVERED','events'=>[['status'=>'DELIVERED','note'=>'Synthetic fixture, no physical delivery.','at'=>now()->toIso8601String()]]]);
            $s=app(App\Services\OrderReturnService::class);
            $c=$s->create($buyer->user_id,['order_id'=>$o->order_id,'listing_id'=>$l->listing_id,'reason'=>'NOT_AS_DESCRIBED','description'=>'ISOLATED TEST - simulated evidence, never customer money.','requested_resolution'=>$resolution],[]);
            $s->review($c->return_id,$resolution==='RETURN_REFUND'?'APPROVE_RETURN':'REFUND_ONLY','ISOLATED TEST - verified synthetic case for browser testing.');
            $cases[$name]=['order_id'=>$o->order_id,'return_id'=>$c->return_id];
        }
        return $cases;
    });
    file_put_contents($file,json_encode($record)); echo "Created two isolated after-sales cases with synthetic payments. No money was moved.\n"; exit;
}
if (($argv[1]??'')!=='cleanup') throw new RuntimeException('Unknown action.');
$ids=array_column($record['after_sales']??[],'return_id');
if (App\Models\CarrierShipment::whereIn('order_return_id',$ids)->where('status','!=','CANCELLED')->exists()) throw new RuntimeException('Preserve fixture until all GHN staging parcels are confirmed cancelled.');
foreach ($record['after_sales']??[] as $case) {
    $order=App\Models\Order::whereKey($case['order_id'])->where('buyer_id',$buyer->user_id)->firstOrFail();
    if (($order->snapshot_data['origin']??'')!=='AFTER_SALES_TEST') throw new RuntimeException('Unexpected order origin.');
    App\Models\OrderReturn::whereKey($case['return_id'])->where('order_id',$order->order_id)->firstOrFail()->delete();
}
unset($record['after_sales']); file_put_contents($file,json_encode($record)); echo "Removed only tagged after-sales cases; all external staging parcels were cancelled.\n";
