<?php

namespace App\Console\Commands;

use App\Models\CarrierShipment;
use App\Services\{CarrierShippingService,GhnStagingGateway};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache,Log};

class SyncGhnStaging extends Command
{
    protected $signature='shipping:sync-ghn-staging';
    protected $description='Read GHN staging only to reconcile outstanding ReLoop shipments; never create orders.';

    public function handle(GhnStagingGateway $gateway,CarrierShippingService $service):int
    {
        if(config('shipping.mode')!=='ghn_staging'||!$gateway->ready()){$this->info('GHN staging not configured; no API calls.');return self::SUCCESS;}
        $rows=CarrierShipment::where('mode','ghn_staging')->whereNotIn('status',['CANCELLED','RECONCILED','RETURNED','RETURN_RECONCILED'])
            ->where(function($q){$q->where('status','!=','DELIVERED')->orWhere('cod_amount','>',0);})
            ->where(function($q){$q->whereNull('synced_at')->orWhere('synced_at','<',now()->subMinutes(2));})
            ->where('updated_at','>',now()->subDays(30))->orderBy('updated_at')->limit(10)->get();
        $ok=0;$failed=0;
        foreach($rows as $shipment){
            $lock=Cache::lock($shipment->lockKey(),45);if(!$lock->get())continue;
            try{$service->sync($shipment);$ok++;}catch(\Throwable $e){$failed++;$shipment->update(['synced_at'=>now(),'last_error'=>'Chưa đồng bộ được GHN staging. Kiểm tra kết nối và đối chiếu vận đơn.']);Log::warning('GHN staging scheduled sync failed',['shipment_id'=>$shipment->id,'exception_class'=>get_class($e)]);}finally{$lock->release();}
        }
        $this->info('GHN staging sync: '.$ok.' updated, '.$failed.' need review.');return self::SUCCESS;
    }
}
