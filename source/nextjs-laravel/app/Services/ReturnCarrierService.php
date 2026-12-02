<?php
namespace App\Services;

use App\Models\{CarrierEvent,CarrierShipment,OrderReturn,ShippingQuote,User};
use Carbon\Carbon;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReturnCarrierService
{
    public function __construct(private GhnStagingGateway $ghn, private OrderReturnService $returns) {}
    private function fail(string $message): never { throw ValidationException::withMessages(['shipping'=>[$message]]); }
    private function guard(): void { abort_unless(app()->environment(['local','testing']) && config('shipping.mode')==='ghn_staging',422,'Chỉ kết nối GHN staging cho hàng hoàn.'); }
    private function latest(OrderReturn $case): ?CarrierShipment { return $case->carrierShipments()->orderByDesc('attempt')->first(); }
    public function editable(OrderReturn $case): bool
    {
        $s=$this->latest($case);
        return in_array($case->status,['APPROVED','AWAITING_SHIPMENT']) && (!$s || $s->status==='CANCELLED') && !$case->external_tracking && $case->approved_resolution==='RETURN_REFUND';
    }
    public function address(User $buyer, OrderReturn $case, array $data): OrderReturn
    {
        $this->guard(); abort_unless($case->user_id===$buyer->user_id,403); $this->ghn->validateAddress($data['address']);
        return DB::transaction(function () use ($case,$data) {
            $case=$this->returns->locked($case->return_id); if (!$this->editable($case)) $this->fail('Địa chỉ đã khóa hoặc hồ sơ không cần trả hàng.');
            $this->returns->assertShippingDeadline($case);
            if ((int)$case->address_version!==(int)$data['expected_version']) $this->fail('Địa chỉ vừa thay đổi. Tải lại trước khi lưu.');
            $a=$data['address']; $case->update(['carrier_pickup_address'=>$a,'address_version'=>$case->address_version+1,'pickup_method'=>'DOOR_TO_DOOR_PICKUP','pickup_address'=>implode(', ',[$a['address'],$a['ward'],$a['province']]),'contact_name'=>$a['name'],'contact_phone'=>$a['phone'],'status'=>'AWAITING_SHIPMENT','tracking_code'=>$case->tracking_code?:'RLT-RTN-'.strtoupper(Str::random(10))]);
            $this->returns->event($case,'Khách xác nhận địa chỉ lấy hàng. Chờ ReLoop tạo vận đơn GHN staging.'); return $case;
        },3);
    }
    private function stamp(OrderReturn $c): string
    {
        return hash('sha256',json_encode(['id'=>$c->return_id,'address'=>$c->carrier_pickup_address,'version'=>$c->address_version,'value'=>(int)$c->refund_amount+(int)$c->wallet_refund_amount,'context'=>$this->ghn->context()],JSON_UNESCAPED_UNICODE));
    }
    public function quote(OrderReturn $c, array $parcel): ShippingQuote
    {
        $this->guard(); if (!$this->editable($c)||!$c->carrier_pickup_address) $this->fail('Khách cần xác nhận địa chỉ lấy hàng trước.'); $this->returns->assertShippingDeadline($c);
        $address=$c->carrier_pickup_address; $this->ghn->validateAddress($address); $warehouse=$this->ghn->origin();
        if (empty($warehouse['is_new_address'])) $this->fail('Kho hàng hoàn cần địa chỉ hai cấp RELOOP_SHIPPING_ORIGIN_*.');
        $value=(int)$c->refund_amount+(int)$c->wallet_refund_amount;
        $items=[['name'=>mb_substr($c->listing?->title??'Thiết bị hoàn trả',0,120),'code'=>$c->listing_id,'quantity'=>1,'price'=>$value]];
        $payload=$this->ghn->payload($warehouse,$parcel,$items,$value,0,null,$address+['is_new_address'=>true]);
        $payload['note']='RELOOP B2C RETURN STAGING - KHONG THU COD - KHONG GIAO HANG THAT';
        $r=$this->ghn->request('POST','/v2/shipping-order/preview',$payload); $fee=$r['total_fee']??null;
        if (!is_int($fee)||$fee<0||$fee>10000000) $this->fail('Báo phí GHN không hợp lệ.');
        return ShippingQuote::create(['user_id'=>$c->user_id,'mode'=>'ghn_staging','fingerprint'=>$this->stamp($c),'fee'=>$fee,'expires_at'=>now()->addMinutes(10),
            'details'=>['kind'=>'B2C_RETURN','order_return_id'=>$c->return_id,'shop_id'=>$warehouse['shop_id'],'parcel'=>$parcel,'payload'=>$payload,'pricing'=>['fee'=>$fee,'estimate'=>'ReLoop chịu cước gửi trả trên GHN staging']]]);
    }
    public function create(User $admin, OrderReturn $case, array $data): CarrierShipment
    {
        $this->guard(); abort_unless($admin->hasRole('ADMIN'),403); $lock=Cache::lock('carrier-order-'.$case->order_id,45); abort_unless($lock->get(),409);
        try {
            $created=false;
            $s=DB::transaction(function () use ($case,$data,&$created) {
                $c=$this->returns->locked($case->return_id); $previous=$this->latest($c);
                if ($previous && $previous->status!=='CANCELLED') return $previous;
                if (!$this->editable($c)) $this->fail('Hồ sơ không còn đủ điều kiện tạo vận đơn.'); $this->returns->assertShippingDeadline($c);
                $q=ShippingQuote::whereKey($data['shipping_quote_id'])->where('user_id',$c->user_id)->lockForUpdate()->first();
                if (!$q||$q->mode!=='ghn_staging'||($q->details['kind']??'')!=='B2C_RETURN'||($q->details['order_return_id']??'')!==$c->return_id||$q->expires_at->isPast()||!hash_equals($q->fingerprint,$this->stamp($c))||(int)$q->fee!==(int)$data['expected_fee']) $this->fail('Báo phí hết hạn hoặc địa chỉ/kho thay đổi. Hãy tính lại cước.');
                $id=(string)Str::uuid(); $ref='RLTRMA-'.str_replace('-','',$id); $payload=$q->details['payload']; $payload['client_order_code']=$ref;
                $s=CarrierShipment::create(['id'=>$id,'order_return_id'=>$c->return_id,'attempt'=>($previous?->attempt??0)+1,'direction'=>'CUSTOMER_RETURN','shipping_quote_id'=>$q->id,'mode'=>'ghn_staging','partner_reference'=>$ref,'operation'=>'CREATE','cod_amount'=>0,'quoted_fee'=>$q->fee,'parcel'=>$q->details['parcel'],'request_data'=>$payload]); $created=true; return $s;
            },3);
            if (!$created) return $s;
            try {
                $r=$this->ghn->request('POST','/v2/shipping-order/create',$s->request_data);
                if (!is_string($r['order_code']??null)||!preg_match('/^[A-Za-z0-9-]{3,150}$/',$r['order_code'])) $this->fail('Chưa xác định được mã GHN, cần đồng bộ theo tham chiếu.');
                $s->update(['carrier_code'=>$r['order_code'],'actual_fee'=>is_int($r['total_fee']??null)&&$r['total_fee']>=0?$r['total_fee']:null,'operation'=>null]);
                return $this->apply($s,'ready_to_pick',now()->toIso8601String());
            } catch (\Throwable $e) { $s->update(['status'=>'UNCERTAIN','operation'=>null,'last_error'=>'Kết quả tạo chưa chắc chắn. Đồng bộ theo tham chiếu, không tạo lại.']); throw $e; }
        } finally { $lock->release(); }
    }
    public function sync(CarrierShipment $s): CarrierShipment
    {
        $this->guard(); $q=ShippingQuote::find($s->shipping_quote_id);
        if (!$q||(string)($q->details['shop_id']??'')!==(string)config('shipping.ghn_shop_id')) $this->fail('Kho GHN không khớp vận đơn hoàn.');
        $r=$this->ghn->request('GET',$s->carrier_code?'/v2/shipping-order/detail':'/v2/shipping-order/detail-by-client-code',$s->carrier_code?['order_code'=>$s->carrier_code]:['client_order_code'=>$s->partner_reference]);
        $reference=($r['client_order_code']??'')===$s->partner_reference||($s->carrier_code&&($r['order_code']??'')===$s->carrier_code&&($r['status']??'')==='cancel'&&empty($r['client_order_code']));
        if (!$reference||(string)($r['shop_id']??'')!==(string)config('shipping.ghn_shop_id')||empty($r['order_code'])||($s->carrier_code&&$s->carrier_code!==$r['order_code'])) $this->fail('Mã hãng, kho hoặc tham chiếu không khớp.');
        if (($r['cod_amount']??null)!==0) $this->fail('Hàng hoàn không được thu COD. Chưa áp dụng trạng thái.');
        $s->update(['carrier_code'=>$r['order_code'],'operation'=>null]); return $this->apply($s,$r['status']??'',(string)($r['updated_date']??''));
    }
    public function cancel(CarrierShipment $s): CarrierShipment
    {
        $this->guard(); $lock=Cache::lock($s->lockKey(),45); abort_unless($lock->get(),409);
        try {
            $s->refresh(); if ($s->status==='CANCELLED') return $s;
            if (!in_array($s->status,['CREATED','PICKING_UP','ACCEPTED','PICKUP_FAILED','PICKUP_DELAYED'])) $this->fail('Hãng đã lấy kiện. Liên hệ hỗ trợ GHN để xử lý sự cố/chuyển hoàn.');
            $s->update(['operation'=>'CANCEL_REQUESTED']); $this->ghn->request('POST','/v2/switch-status/cancel',['order_codes'=>[$s->carrier_code],'reason_code'=>'GHN-CANCEL-OTHER','reason'=>'Huy van don hang hoan thu nghiem ReLoop']); return $this->sync($s);
        } finally { $lock->release(); }
    }
    private function apply(CarrierShipment $shipment, string $native, string $time): CarrierShipment
    {
        $map=['ready_to_pick'=>1,'picking'=>12,'money_collect_picking'=>12,'picked'=>3,'storing'=>3,'sorting'=>3,'transporting'=>3,'delivering'=>4,'money_collect_delivering'=>4,'delivered'=>5,'delivery_fail'=>9,'waiting_to_return'=>20,'return'=>20,'return_transporting'=>20,'return_sorting'=>20,'returning'=>20,'return_fail'=>20,'returned'=>21,'cancel'=>-1,'exception'=>13,'lost'=>13,'damage'=>13,'scrap'=>13];
        if (!isset($map[$native])||!$time) $this->fail('Trạng thái hoặc thời gian GHN không hợp lệ.');
        try { $at=Carbon::parse($time); } catch (\Throwable $e) { $this->fail('Thời gian GHN không hợp lệ.'); }
        if ($at->gt(now()->addMinutes(5))) $this->fail('Thời gian GHN vượt quá hiện tại.');
        return DB::transaction(function () use ($shipment,$native,$at,$map) {
            $c=$this->returns->locked($shipment->order_return_id); $s=CarrierShipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail(); $code=$map[$native]; $status=CarrierShippingService::STATES[$code];
            $allowed=(!$s->carrier_updated_at||$at->gte($s->carrier_updated_at))&&(!in_array($s->status,['CANCELLED','DELIVERED','RETURNED'])||$s->status===$status);
            $rank=['CREATED'=>1,'PICKING_UP'=>2,'PICKED_UP'=>3,'DELIVERING'=>4,'DELIVERY_FAILED'=>4,'DELIVERED'=>5,'RETURNING'=>6,'RETURNED'=>7];
            if (isset($rank[$s->status],$rank[$status])&&$rank[$status]<$rank[$s->status]) $allowed=false;
            $key=hash('sha256',$s->id.'|'.$native.'|'.$at->toIso8601String()); if (CarrierEvent::where('dedupe_key',$key)->exists()) return $s;
            CarrierEvent::create(['shipment_id'=>$s->id,'dedupe_key'=>$key,'carrier_status'=>$code,'status'=>$status,'source'=>'GHN_SYNC','note'=>'GHN staging · '.$native,'applied'=>$allowed,'occurred_at'=>$at]); if (!$allowed) return $s;
            $s->update(['status'=>$status,'carrier_status'=>$code,'carrier_updated_at'=>$at,'synced_at'=>now(),'last_error'=>in_array($code,[13,20,21])?'Kiện gặp sự cố hoặc quay lại người gửi. Cần đối soát; chưa xác nhận kho đã nhận và chưa hoàn tiền.':null]);
            $next=$code===5?'WAREHOUSE_ARRIVED':(in_array($code,[3,4,9])?'IN_TRANSIT':null);
            if ($next && in_array($c->status,['AWAITING_SHIPMENT','IN_TRANSIT']) && $c->status!==$next) { $c->update(['status'=>$next]); $this->returns->event($c,$next==='WAREHOUSE_ARRIVED'?'GHN báo giao kiện đến kho. Chờ kho xác nhận nhận và kiểm tra thiết bị.':'GHN đã nhận kiện trả hàng từ khách.'); }
            return $s;
        },3);
    }
}
