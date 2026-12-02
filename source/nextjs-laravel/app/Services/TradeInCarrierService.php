<?php

namespace App\Services;

use App\Models\{CarrierEvent,CarrierShipment,ShippingQuote,TradeInRequest,User};
use Carbon\Carbon;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** C2B transport only. It never creates an acquisition, payout or COD transaction. */
class TradeInCarrierService
{
    public function __construct(private GhnStagingGateway $ghn,private LogisticsService $logistics){}
    private function fail(string $message):never{throw ValidationException::withMessages(['shipping'=>[$message]]);}
    private function guard():void{abort_unless(app()->environment(['local','testing'])&&config('shipping.mode')==='ghn_staging',422,'Thu mua qua GHN chỉ hoạt động trong môi trường staging đã cấu hình.');}
    private function latest(TradeInRequest $trade,string $direction):?CarrierShipment{return CarrierShipment::where('trade_request_id',$trade->request_id)->where('direction',$direction)->orderByDesc('attempt')->first();}
    public function canPrepare(TradeInRequest $trade,string $direction):bool
    {
        if($direction==='INBOUND')return $trade->delivery_method===LogisticsService::DELIVERY_DOOR_TO_DOOR&&$trade->logistics_status===LogisticsService::STATUS_PICKUP_SCHEDULED&&!in_array($trade->status,['REJECTED','ACCEPTED','PAID_OUT','CANCELLED','COMPLETED']);
        return $direction==='RETURN'&&$trade->status==='REJECTED'&&$trade->logistics_status===LogisticsService::STATUS_RETURN_PENDING&&$trade->reverseShipment!==null;
    }
    private function editable(TradeInRequest $trade,string $direction):bool
    {
        $shipment=$this->latest($trade,$direction);
        return $this->canPrepare($trade,$direction)&&(!$shipment||$shipment->status==='CANCELLED');
    }
    public function saveAddress(User $user,TradeInRequest $trade,array $data):TradeInRequest
    {
        $this->guard();abort_unless($trade->user_id===$user->user_id,403);$this->ghn->validateAddress($data['address']);
        return DB::transaction(function()use($trade,$data){
            $t=TradeInRequest::whereKey($trade->request_id)->lockForUpdate()->firstOrFail();$direction=$data['direction'];
            if(!$this->editable($t,$direction))$this->fail('Địa chỉ đã khóa do vận đơn hoặc tiến trình hồ sơ. Xử lý vận đơn trước khi thay đổi.');
            if((int)$data['expected_version']!==$t->carrier_address_version)$this->fail('Địa chỉ vừa thay đổi. Tải lại trước khi lưu.');
            $address=$data['address'];$full=implode(', ',[$address['address'],$address['ward'],$address['province']]);
            $t->setAttribute($direction==='INBOUND'?'carrier_pickup_address':'carrier_return_address',$address);$t->carrier_address_version++;
            if($direction==='INBOUND'){$t->pickup_address=$full;$t->pickup_contact_name=$address['name'];$t->pickup_contact_phone=$address['phone'];}
            else $t->reverseShipment->update(['recipient_name'=>$address['name'],'recipient_phone'=>$address['phone'],'return_address'=>$full]);
            $t->save();$this->logistics->recordTrackingEvent($t,$t->logistics_status,'Đã xác nhận địa chỉ '.($direction==='INBOUND'?'gửi máy':'nhận lại máy'),'Khách xác nhận thông tin giao nhận. Chưa tạo vận đơn GHN.');
            return $t;
        },3);
    }
    private function stamp(TradeInRequest $trade,string $direction):string
    {
        return hash('sha256',json_encode(['request'=>$trade->request_id,'direction'=>$direction,'version'=>$trade->carrier_address_version,
            'address'=>$direction==='INBOUND'?$trade->carrier_pickup_address:$trade->carrier_return_address,'value'=>(int)$trade->preliminary_price,
            'reverse'=>$direction==='RETURN'?$trade->reverseShipment?->shipment_id:null,'context'=>$this->ghn->context()],JSON_UNESCAPED_UNICODE));
    }
    public function quote(TradeInRequest $trade,array $data):ShippingQuote
    {
        $this->guard();$direction=$data['direction'];if(!$this->editable($trade,$direction))$this->fail('Hồ sơ chưa đủ điều kiện tính phí cho chiều vận chuyển này.');
        $address=$direction==='INBOUND'?$trade->carrier_pickup_address:$trade->carrier_return_address;if(!$address)$this->fail('Khách cần xác nhận địa chỉ theo tỉnh/thành và phường/xã trước.');
        $this->ghn->validateAddress($address);$warehouse=$this->ghn->origin();
        if(empty($warehouse['is_new_address'])||empty($warehouse['province'])||empty($warehouse['ward']))$this->fail('Kho C2B cần cấu hình địa chỉ hai cấp trong RELOOP_SHIPPING_ORIGIN_*.');
        $parcel=collect($data)->only(['weight_g','length_cm','width_cm','height_cm'])->all();
        $items=[['name'=>mb_substr($trade->productModel?->model_name??'Thiết bị thu mua',0,120),'code'=>$trade->request_id,'quantity'=>1,'price'=>(int)$trade->preliminary_price]];
        $sender=$direction==='INBOUND'?$address+['is_new_address'=>true]:$warehouse;$recipient=$direction==='INBOUND'?$warehouse:$address;
        $payload=$this->ghn->payload($recipient,$parcel,$items,(int)$trade->preliminary_price,0,null,$sender);
        $payload['note']='RELOOP C2B STAGING - '.$direction.' - KHONG THU COD, KHONG GIAO HANG THAT';
        $preview=$this->ghn->request('POST','/v2/shipping-order/preview',$payload);$fee=$preview['total_fee']??null;
        if(!is_int($fee)||$fee<0||$fee>10000000)$this->fail('Báo phí GHN staging không hợp lệ.');
        return ShippingQuote::create(['user_id'=>$trade->user_id,'mode'=>'ghn_staging','fingerprint'=>$this->stamp($trade,$direction),'fee'=>$fee,
            'details'=>['kind'=>'C2B','trade_request_id'=>$trade->request_id,'direction'=>$direction,'shop_id'=>$warehouse['shop_id'],'parcel'=>$parcel,'payload'=>$payload,'pricing'=>['fee'=>$fee,'estimate'=>'Theo GHN staging, không giao hàng thật','expected_delivery_time'=>$preview['expected_delivery_time']??null]],'expires_at'=>now()->addMinutes(10)]);
    }
    public function create(User $admin,TradeInRequest $trade,array $data):CarrierShipment
    {
        $this->guard();abort_unless($admin->hasRole('ADMIN'),403);$lock=Cache::lock('carrier-trade-'.$trade->request_id,45);abort_unless($lock->get(),409,'Đang xử lý giao nhận hồ sơ này.');
        try{
            $created=false;
            $s=DB::transaction(function()use($trade,$data,&$created){
                $t=TradeInRequest::whereKey($trade->request_id)->lockForUpdate()->firstOrFail();$direction=$data['direction'];$previous=$this->latest($t,$direction);
                if($previous&&$previous->status!=='CANCELLED')return $previous;
                if(!$this->editable($t,$direction))$this->fail('Trạng thái hồ sơ đã thay đổi, không tạo được vận đơn.');
                $q=ShippingQuote::whereKey($data['shipping_quote_id'])->where('user_id',$t->user_id)->lockForUpdate()->first();
                if(!$q||($q->details['kind']??'')!=='C2B'||($q->details['trade_request_id']??'')!==$t->request_id||($q->details['direction']??'')!==$direction||$q->expires_at->isPast()||!hash_equals($q->fingerprint,$this->stamp($t,$direction))||(int)$q->fee!==(int)$data['expected_fee'])$this->fail('Báo phí hết hạn hoặc địa chỉ, kho, thiết bị đã thay đổi. Tính lại phí trước khi tạo vận đơn.');
                $id=(string)Str::uuid();$reference='RLTC2B-'.($direction==='INBOUND'?'I':'R').'-'.str_replace('-','',$id);$payload=$q->details['payload'];$payload['client_order_code']=$reference;
                $s=CarrierShipment::create(['id'=>$id,'trade_request_id'=>$t->request_id,'direction'=>$direction,'attempt'=>($previous?->attempt??0)+1,'shipping_quote_id'=>$q->id,'mode'=>'ghn_staging','partner_reference'=>$reference,
                    'operation'=>'CREATE','cod_amount'=>0,'quoted_fee'=>$q->fee,'parcel'=>$q->details['parcel'],'request_data'=>$payload]);$created=true;return $s;
            },3);
            if(!$created)return $s;
            try{
                $r=$this->ghn->request('POST','/v2/shipping-order/create',$s->request_data);
                if(!is_string($r['order_code']??null)||!preg_match('/^[A-Za-z0-9-]{3,150}$/',$r['order_code']))$this->fail('Chưa xác định được mã GHN. Đồng bộ theo mã tham chiếu trước khi thử lại.');
                $s->update(['carrier_code'=>$r['order_code'],'actual_fee'=>is_int($r['total_fee']??null)&&$r['total_fee']>=0?$r['total_fee']:null,'operation'=>null]);
                return $this->apply($s,'ready_to_pick',now()->toIso8601String(),'CREATE');
            }catch(\Throwable $e){$s->update(['status'=>'UNCERTAIN','operation'=>null,'last_error'=>'Kết quả tạo chưa chắc chắn. Đồng bộ theo mã tham chiếu, không tạo lại.']);throw $e;}
        }finally{$lock->release();}
    }
    public function sync(CarrierShipment $s):CarrierShipment
    {
        $this->guard();$q=ShippingQuote::find($s->shipping_quote_id);
        if(!$q||(string)($q->details['shop_id']??'')!==(string)config('shipping.ghn_shop_id'))$this->fail('Shop ID không khớp kho của vận đơn C2B.');
        $r=$this->ghn->request('GET',$s->carrier_code?'/v2/shipping-order/detail':'/v2/shipping-order/detail-by-client-code',$s->carrier_code?['order_code'=>$s->carrier_code]:['client_order_code'=>$s->partner_reference]);
        $reference=($r['client_order_code']??'')===$s->partner_reference||($s->carrier_code&&($r['order_code']??'')===$s->carrier_code&&($r['status']??'')==='cancel'&&empty($r['client_order_code']));
        if(!$reference||(string)($r['shop_id']??'')!==(string)config('shipping.ghn_shop_id')||empty($r['order_code'])||($s->carrier_code&&$s->carrier_code!==$r['order_code']))$this->fail('GHN trả về kho, mã tham chiếu hoặc vận đơn không khớp hồ sơ thu mua.');
        if(($r['cod_amount']??null)!==0)$this->fail('Vận đơn thu mua phải có COD bằng 0. Chưa áp dụng trạng thái hoặc chi trả.');
        $s->update(['carrier_code'=>$r['order_code'],'operation'=>null]);
        $result=$this->apply($s,$r['status']??'',(string)($r['updated_date']??''),'GHN_SYNC');$result->update(['synced_at'=>now()]);return $result;
    }
    public function cancel(CarrierShipment $s):CarrierShipment
    {
        $this->guard();$lock=Cache::lock($s->lockKey(),45);abort_unless($lock->get(),409);
        try{
            $s->refresh();if($s->status==='CANCELLED')return $s;
            if(!in_array($s->status,['CREATED','PICKING_UP','ACCEPTED','PICKUP_FAILED','PICKUP_DELAYED']))$this->fail('Chỉ yêu cầu hủy khi GHN chưa lấy máy. Nếu đã lấy hàng, cần xử lý sự cố/chuyển hoàn với hãng.');
            $s->update(['operation'=>'CANCEL_REQUESTED']);$this->ghn->request('POST','/v2/switch-status/cancel',['order_codes'=>[$s->carrier_code],'reason_code'=>'GHN-CANCEL-OTHER','reason'=>'Huy van don thu mua thu nghiem ReLoop']);return $this->sync($s);
        }finally{$lock->release();}
    }
    private function apply(CarrierShipment $shipment,string $native,string $time,string $source):CarrierShipment
    {
        $map=['ready_to_pick'=>1,'picking'=>12,'money_collect_picking'=>12,'picked'=>3,'storing'=>3,'sorting'=>3,'transporting'=>3,'delivering'=>4,'money_collect_delivering'=>4,'delivered'=>5,'delivery_fail'=>9,'waiting_to_return'=>20,'return'=>20,'return_transporting'=>20,'return_sorting'=>20,'returning'=>20,'return_fail'=>20,'returned'=>21,'cancel'=>-1,'exception'=>13,'lost'=>13,'damage'=>13,'scrap'=>13];
        if(!isset($map[$native])||!$time)$this->fail('Trạng thái hoặc thời gian GHN chưa hợp lệ.');
        try{$at=Carbon::parse($time);}catch(\Throwable $e){$this->fail('Thời gian GHN không hợp lệ.');}if($at->gt(now()->addMinutes(5)))$this->fail('Thời gian GHN vượt quá hiện tại.');
        return DB::transaction(function()use($shipment,$native,$source,$map,$at){
            $t=TradeInRequest::whereKey($shipment->trade_request_id)->lockForUpdate()->firstOrFail();$s=CarrierShipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();$code=$map[$native];$status=CarrierShippingService::STATES[$code];
            $allowed=(!$s->carrier_updated_at||$at->gte($s->carrier_updated_at))&&(!in_array($s->status,['CANCELLED','DELIVERED','RETURNED'])||$s->status===$status);
            $rank=['CREATED'=>1,'PICKING_UP'=>2,'PICKED_UP'=>3,'DELIVERING'=>4,'DELIVERY_FAILED'=>4,'DELIVERED'=>5,'RETURNING'=>6,'RETURNED'=>7];
            if(isset($rank[$s->status],$rank[$status])&&$rank[$status]<$rank[$s->status])$allowed=false;
            $dedupe=hash('sha256',$s->id.'|'.$native.'|'.$at->toIso8601String());if(CarrierEvent::where('dedupe_key',$dedupe)->exists())return $s;
            CarrierEvent::create(['shipment_id'=>$s->id,'dedupe_key'=>$dedupe,'carrier_status'=>$code,'status'=>$status,'source'=>$source,'note'=>'GHN staging · '.$native,'applied'=>$allowed,'occurred_at'=>$at]);if(!$allowed)return $s;
            $s->update(['status'=>$status,'carrier_status'=>$code,'carrier_updated_at'=>$at,'synced_at'=>now(),'last_error'=>in_array($code,[13,20,21])?'Vận đơn gặp sự cố hoặc quay về nơi gửi. Cần nhân viên đối chiếu; không tự tạo lại hoặc xác nhận đã trả máy.':null]);
            if($s->direction==='RETURN')$t->reverseShipment?->update(['carrier_name'=>'GHN staging']);
            $next=null;
            if($s->direction==='INBOUND'){
                if(in_array($code,[3,4,9])&&in_array($t->logistics_status,['PICKUP_SCHEDULED','IN_TRANSIT']))$next='IN_TRANSIT';
                if($code===5&&in_array($t->logistics_status,['PICKUP_SCHEDULED','IN_TRANSIT']))$next='WAREHOUSE_ARRIVED';
            }else{
                if(in_array($code,[3,4,9])&&in_array($t->logistics_status,['RETURN_PENDING','RETURN_IN_TRANSIT']))$next='RETURN_IN_TRANSIT';
                if($code===5&&in_array($t->logistics_status,['RETURN_PENDING','RETURN_IN_TRANSIT']))$next='RETURNED';
            }
            if($next&&$t->logistics_status!==$next)$this->logistics->updateLogisticsStatus($t,$next,'GHN staging '.$s->carrier_code.': '.($next==='WAREHOUSE_ARRIVED'?'Đã giao kiện đến kho; chờ kho kiểm tra niêm phong và đúng thiết bị.':(LogisticsService::STATUS_METADATA[$next]['description']??$next)));
            return $s;
        },3);
    }
    public function room(TradeInRequest $trade):array
    {
        $service=app(CarrierShippingService::class);$shipments=CarrierShipment::where('trade_request_id',$trade->request_id)->latest()->get();
        return ['request_id'=>$trade->request_id,'version'=>$trade->carrier_address_version,'pickup_address'=>$trade->carrier_pickup_address,'return_address'=>$trade->carrier_return_address,
            'delivery_method'=>$trade->delivery_method,'status'=>$trade->logistics_status,'connection'=>$service->options(),'shipments'=>$shipments->map(fn($s)=>$service->present($s)),
            'can_edit_inbound'=>$this->editable($trade,'INBOUND'),'can_edit_return'=>$this->editable($trade,'RETURN'),'return_required'=>$trade->reverseShipment!==null,
            'fee_policy'=>'ReLoop chịu cước hai chiều trong bản thử nghiệm, không trừ vào tiền thu mua và không thu COD.'];
    }
}
