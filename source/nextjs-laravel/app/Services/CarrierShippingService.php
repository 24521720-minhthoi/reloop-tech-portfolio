<?php

namespace App\Services;

use App\Models\{CarrierEvent,CarrierShipment,Listing,Order,OrderFulfillment,OrderReturn,PaymentTransaction,Reservation,ShippingQuote,User};
use Carbon\Carbon;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CarrierShippingService
{
    public const STATES=[-1=>'CANCELLED',1=>'CREATED',2=>'ACCEPTED',3=>'PICKED_UP',4=>'DELIVERING',5=>'DELIVERED',6=>'RECONCILED',7=>'PICKUP_FAILED',8=>'PICKUP_DELAYED',9=>'DELIVERY_FAILED',10=>'DELIVERY_DELAYED',11=>'RETURN_RECONCILED',12=>'PICKING_UP',13=>'COMPENSATION',20=>'RETURNING',21=>'RETURNED'];
    public const LABELS=['PREPARING'=>'Đang chuẩn bị yêu cầu','UNCERTAIN'=>'Cần đối chiếu kết quả tạo vận đơn','CREATED'=>'Đã tạo vận đơn','ACCEPTED'=>'Hãng đã tiếp nhận','PICKING_UP'=>'Đang lấy hàng','PICKED_UP'=>'Đã lấy hàng','DELIVERING'=>'Đang giao hàng','DELIVERED'=>'Đã giao, chưa đối soát','RECONCILED'=>'Đã đối soát','PICKUP_FAILED'=>'Lấy hàng thất bại','PICKUP_DELAYED'=>'Hoãn lấy hàng','DELIVERY_FAILED'=>'Giao hàng thất bại','DELIVERY_DELAYED'=>'Hoãn giao hàng','RETURNING'=>'Đang chuyển hoàn','RETURNED'=>'Hãng báo đã trả hàng','RETURN_RECONCILED'=>'Đối soát chuyển hoàn','COMPENSATION'=>'Chờ xử lý bồi hoàn','CANCELLED'=>'Đã hủy vận đơn'];

    public function __construct(private GhtkStagingGateway $gateway, private GhnStagingGateway $ghn){}
    public function ready(string $mode):bool{return $mode==='ghn_staging'?$this->ghn->ready():$this->gateway->ready($mode);}
    public function label(string $mode):string{return match($mode){'demo'=>'Mô phỏng nội bộ','ghn_staging'=>'GHN staging',default=>'GHTK staging'};}
    private function fail(string $message):never{throw ValidationException::withMessages(['shipping'=>[$message]]);}
    private function guard():void{abort_unless(app()->environment(['local','testing']),404,'Tích hợp này chỉ dành cho môi trường thử nghiệm.');}
    public function options():array
    {
        $mode=config('shipping.mode');$enabled=app()->environment(['local','testing']);
        return ['mode'=>$mode,'label'=>$this->label($mode),'enabled'=>$enabled,'ready'=>$this->ready($mode),'demo'=>$mode==='demo','message'=>match($mode){'demo'=>'Mô phỏng nội bộ, chưa kết nối hãng vận chuyển.','ghn_staging'=>'Kết nối môi trường thử nghiệm GHN; không gọi shipper và không thu COD thật. Cần token staging và Shop ID.',default=>'Chỉ gọi máy chủ staging GHTK. Cần token, mã shop và kho gửi thử nghiệm.'}];
    }
    private function fingerprint(array $ids,array $address):string
    {
        $listings=Listing::whereIn('listing_id',$ids)->orderBy('listing_id')->get(['listing_id','price','passport_version_id']);
        $a=[];foreach(['name','phone','province','ward','address','province_id','ward_id'] as $key)$a[$key]=trim((string)($address[$key]??''));
        return hash('sha256',json_encode(['items'=>$listings->map(fn($l)=>$l->only(['listing_id','price','passport_version_id']))->all(),'address'=>$a],JSON_UNESCAPED_UNICODE));
    }
    public function quote(User $user,array $data):ShippingQuote
    {
        $this->guard();$mode=config('shipping.mode');
        abort_unless($this->ready($mode),422,'Chưa đủ cấu hình kết nối hãng vận chuyển thử nghiệm.');
        $rows=Listing::with('deviceUnit.productModel.category')->whereIn('listing_id',$data['listing_ids'])->where('status','ACTIVE')->get();
        if($rows->count()!==count($data['listing_ids']))$this->fail('Một thiết bị không còn sẵn sàng bán. Tải lại giỏ hàng.');
        if(\App\Models\CartItem::whereHas('cart',fn($q)=>$q->where('user_id',$user->user_id))->whereIn('listing_id',$data['listing_ids'])->count()!==count($data['listing_ids']))$this->fail('Chọn thiết bị trong giỏ hàng của bạn trước khi tính phí.');
        $grams=$rows->sum(function($l){$name=Str::lower(Str::ascii($l->deviceUnit?->productModel?->category?->name??''));return str_contains($name,'laptop')?2500:(str_contains($name,'bang')?1200:(str_contains($name,'anh')?1800:500));});
        $parcel=['weight_g'=>$grams,'length_cm'=>35,'width_cm'=>25,'height_cm'=>max(10,$rows->count()*5),'estimated'=>true];
        if($mode==='ghn_staging'){
            $this->ghn->validateAddress($data['shipping_address']);$origin=$this->ghn->origin();
            $items=$rows->map(fn($l)=>['name'=>mb_substr($l->title,0,120),'code'=>$l->listing_id,'quantity'=>1,'price'=>(int)$l->price])->all();
            $preview=$this->ghn->request('POST','/v2/shipping-order/preview',$this->ghn->payload($data['shipping_address'],$parcel,$items,(int)$rows->sum('price'),0,null,$origin));
            $fee=['fee'=>$this->validFee($preview['total_fee']??null),'components'=>$preview['fee']??[],'estimate'=>'Dự kiến trên môi trường GHN staging','expected_delivery_time'=>$preview['expected_delivery_time']??null,'insurance_value'=>min(5000000,(int)$rows->sum('price'))];
        }else{$fee=$this->gateway->quote($mode,$data['shipping_address'],$parcel,(int)$rows->sum('price'));$origin=$this->gateway->origin($mode);}
        return ShippingQuote::create(['user_id'=>$user->user_id,'mode'=>$mode,'fingerprint'=>$this->fingerprint($data['listing_ids'],$data['shipping_address']),'fee'=>$fee['fee'],'details'=>['parcel'=>$parcel,'pricing'=>$fee,'origin'=>$origin,'context'=>$mode==='ghn_staging'?$this->ghn->context():null],'expires_at'=>now()->addMinutes(10)]);
    }
    public function quoteView(ShippingQuote $quote):array
    {
        return ['id'=>$quote->id,'mode'=>$quote->mode,'label'=>$this->label($quote->mode),'fee'=>(int)$quote->fee,'parcel'=>$quote->details['parcel'],'pricing'=>$quote->details['pricing'],'expires_at'=>$quote->expires_at->toIso8601String()];
    }
    public function checkoutQuote(User $user,array $data,bool $lock=true):ShippingQuote
    {
        $this->guard();$query=ShippingQuote::whereKey($data['shipping_quote_id']??'')->where('user_id',$user->user_id);if($lock)$query->lockForUpdate();$q=$query->first();
        if(!$q||$q->expires_at->isPast()||$q->mode!==config('shipping.mode')||!hash_equals($q->fingerprint,$this->fingerprint($data['listing_ids'],$data['shipping_address'])))$this->fail('Báo phí đã hết hạn hoặc địa chỉ/sản phẩm đã thay đổi. Hãy tính lại phí vận chuyển.');
        if($q->mode==='ghn_staging'&&(!$this->ghn->ready()||($q->details['context']??'')!==$this->ghn->context()))$this->fail('Kết nối hoặc kho GHN staging đã thay đổi. Hãy tính lại phí.');
        return $q;
    }
    private function validFee(mixed $fee):int
    {
        if(!is_int($fee)||$fee<0||$fee>10000000)$this->fail('GHN staging trả về phí vận chuyển không hợp lệ.');
        return $fee;
    }
    private function eligible(Order $order):void
    {
        if(!($order->status==='PAID'||($order->status==='CONFIRMED'&&$order->payment_method==='COD')))$this->fail('Chỉ tạo vận đơn cho đơn đã thanh toán hoặc COD đã xác nhận.');
        if($order->cancellation&&in_array($order->cancellation->status,['REQUESTED','APPROVED']))$this->fail('Cần xử lý yêu cầu hủy trước khi tạo vận đơn.');
        if(OrderReturn::where('order_id',$order->order_id)->whereNotIn('status',['REJECTED','CANCELLED'])->exists())$this->fail('Đơn đang có yêu cầu trả hàng.');
        if($order->fulfillment&&$order->fulfillment->status!=='UNFULFILLED')$this->fail('Đơn đã có giao nhận. Không tạo vận đơn thứ hai.');
        if(!$order->shipping_address)$this->fail('Đơn cũ chưa có địa chỉ giao hàng đầy đủ.');
    }
    private function payload(Order $order,CarrierShipment $shipment,array $origin):array
    {
        $a=$order->shipping_address;$weight=$shipment->parcel['weight_g'];$items=$order->items;
        if($shipment->mode==='ghn_staging')return $this->ghn->payload($a,$shipment->parcel,$items->map(fn($i)=>['name'=>mb_substr($i->product_name,0,120),'code'=>$i->listing_id,'quantity'=>1,'price'=>(int)$i->unit_price])->all(),(int)$order->subtotal,(int)$shipment->cod_amount,$shipment->partner_reference,$origin);
        return ['products'=>$items->map(fn($i)=>['name'=>mb_substr($i->product_name,0,120),'weight'=>round($weight/1000/max(1,$items->count()),3),'quantity'=>1,'product_code'=>$i->listing_id])->all(),
            'order'=>['id'=>$shipment->partner_reference,'pick_name'=>$origin['name'],'pick_tel'=>$origin['phone'],'pick_province'=>$origin['province'],'pick_ward'=>$origin['ward'],'pick_address'=>$origin['address'],
                'name'=>$a['name'],'tel'=>$a['phone'],'province'=>$a['province'],'ward'=>$a['ward'],'address'=>$a['address'],'hamlet'=>'Khác',
                'email'=>$order->contact_email,'pick_money'=>$shipment->cod_amount,'is_freeship'=>1,'value'=>(int)($order->subtotal?:$order->items->sum('unit_price')),
                'transport'=>'road','pick_option'=>'cod','weight_option'=>'kilogram','total_weight'=>$weight/1000,'note'=>'RELOOP TEST - KHONG GIAO HANG THAT']];
    }
    public function create(User $admin,string $id,array $parcel):CarrierShipment
    {
        $this->guard();$lock=Cache::lock('carrier-order-'.$id,45);abort_unless($lock->get(),409,'Đang xử lý vận đơn. Hãy chờ rồi cập nhật lại.');
        try {
            $created=false;
            $shipment=DB::transaction(function()use($id,$parcel,&$created){
                $order=Order::whereKey($id)->lockForUpdate()->firstOrFail();
                if($old=CarrierShipment::where('order_id',$id)->first())return $old;
                $this->eligible($order);$quote=$order->shipping_quote_id?ShippingQuote::findOrFail($order->shipping_quote_id):null;$mode=$quote?->mode??config('shipping.mode');
                if(!$this->ready($mode))$this->fail('Thiếu cấu hình kết nối vận chuyển thử nghiệm.');
                if($mode==='ghn_staging'&&(!$quote||(string)($quote->details['origin']['shop_id']??'')!==(string)config('shipping.ghn_shop_id')))$this->fail('Đơn cần báo phí GHN staging và đúng kho đã chọn khi đặt hàng.');
                $shipId=(string)Str::uuid();
                $s=CarrierShipment::create(['id'=>$shipId,'order_id'=>$id,'mode'=>$mode,'partner_reference'=>'RLTTEST-'.str_replace('-','',$shipId),'operation'=>'CREATE','parcel'=>collect($parcel)->except('confirmed')->all(),
                    'cod_amount'=>$order->payment_method==='COD'&&!$order->payments()->where('status','PAID')->exists()?(int)$order->total_amount:0,'quoted_fee'=>(int)$order->shipping_fee]);
                $s->update(['request_data'=>$this->payload($order,$s,$quote?->details['origin']??$this->gateway->origin($mode))]);$created=true;return $s;
            });
            if(!$created)return $shipment;
            // No network calls while a SQL transaction is open. A crash leaves a visible, recoverable reference.
            try {
                if($shipment->mode==='demo')$data=['label'=>'DEMO-'.strtoupper(substr(str_replace('-','',$shipment->id),0,14)),'fee'=>25000+max(0,(int)ceil(($parcel['weight_g']-500)/500))*5000];
                elseif($shipment->mode==='ghn_staging'){
                    $r=$this->ghn->request('POST','/v2/shipping-order/create',$shipment->request_data);
                    $data=['label'=>$r['order_code']??null,'fee'=>$this->validFee($r['total_fee']??null)];
                }else $data=$this->gateway->create($shipment->request_data)['order']??[];
                if(empty($data['label'])||strlen($data['label'])>150)$this->fail('Chưa nhận mã vận đơn hợp lệ. Cần đồng bộ bằng mã tham chiếu.');
                $shipment->update(['carrier_code'=>$data['label'],'actual_fee'=>isset($data['fee'])?(int)$data['fee']:null,'operation'=>null,'last_error'=>null]);
                return $this->apply($shipment,1,now()->toIso8601String(),'CREATE',(int)$shipment->cod_amount,'Tạo vận đơn thử nghiệm');
            }catch(\Throwable $e){$shipment->update(['status'=>'UNCERTAIN','operation'=>null,'last_error'=>'Kết quả tạo chưa chắc chắn. Đồng bộ theo mã tham chiếu; không tạo lại.']);throw $e;}
        }finally{$lock->release();}
    }
    public function sync(CarrierShipment $shipment):CarrierShipment
    {
        $this->guard();
        if($shipment->trade_request_id)return app(TradeInCarrierService::class)->sync($shipment);
        if($shipment->order_return_id)return app(ReturnCarrierService::class)->sync($shipment);
        if($shipment->mode==='demo')return $shipment;
        if($shipment->mode==='ghn_staging')return $this->syncGhn($shipment);
        $r=$this->gateway->track($shipment->carrier_code?:$shipment->partner_reference);
        if(($r['partner_id']??null)!==$shipment->partner_reference||empty($r['label_id']))$this->fail('Kết quả tra cứu không khớp mã tham chiếu ReLoop.');
        if($shipment->carrier_code&&$shipment->carrier_code!==$r['label_id'])$this->fail('Mã vận đơn không khớp.');
        $shipment->update(['carrier_code'=>$r['label_id'],'operation'=>$shipment->operation==='CREATE'?null:$shipment->operation]);
        return $this->apply($shipment,(int)($r['status']??0),$r['modified']??now()->toIso8601String(),'SYNC',(int)($r['pick_money']??-1),$r['status_text']??'Đồng bộ GHTK staging');
    }
    public function cancel(CarrierShipment $shipment):CarrierShipment
    {
        if($shipment->trade_request_id)return app(TradeInCarrierService::class)->cancel($shipment);
        if($shipment->order_return_id)return app(ReturnCarrierService::class)->cancel($shipment);
        $this->guard();$lock=Cache::lock('carrier-order-'.$shipment->order_id,45);abort_unless($lock->get(),409);
        try {
            $shipment->refresh();if($shipment->status==='CANCELLED')return $shipment;
            if(!in_array($shipment->status,['CREATED','ACCEPTED','PICKING_UP','PICKUP_FAILED','PICKUP_DELAYED']))$this->fail('Không hủy trực tiếp khi hàng đã lấy hoặc đang giao. Cần xử lý dừng giao/chuyển hoàn qua hãng.');
            if($shipment->mode==='demo')return $this->apply($shipment,-1,now()->toIso8601String(),'DEMO',$shipment->cod_amount,'Mô phỏng hãng xác nhận hủy vận đơn');
            $shipment->update(['operation'=>'CANCEL_REQUESTED']);
            if($shipment->mode==='ghn_staging')$this->ghn->request('POST','/v2/switch-status/cancel',['order_codes'=>[$shipment->carrier_code],'reason_code'=>'GHN-CANCEL-OTHER','reason'=>'Huy van don thu nghiem do an ReLoop']);
            else $this->gateway->cancel($shipment->carrier_code);
            return $this->sync($shipment);
        }finally{$lock->release();}
    }
    public function requestReturn(CarrierShipment $shipment): CarrierShipment
    {
        $this->guard();
        abort_unless($shipment->mode==='ghn_staging' && $shipment->order_id && !$shipment->trade_request_id && !$shipment->order_return_id,422,'Chỉ áp dụng chuyển hoàn cho vận đơn giao đơn mua GHN staging.');
        $lock=Cache::lock($shipment->lockKey(),45); abort_unless($lock->get(),409);
        try {
            $shipment=$this->sync($shipment);
            $order=$shipment->order;
            if ($order->cancellation?->status!=='REQUESTED' && !OrderReturn::where('order_id',$order->order_id)->where('reason','NOT_RECEIVED')->where('status','REQUESTED')->exists()) $this->fail('Cần có yêu cầu hủy hoặc hồ sơ chưa nhận hàng đang chờ xử lý.');
            if (in_array($shipment->status,['RETURNING','RETURNED'])) return $shipment;
            if ($shipment->operation==='RETURN_REQUESTED') $this->fail('Đã gửi yêu cầu chuyển hoàn nhưng kết quả chưa chắc chắn. Đồng bộ hoặc liên hệ GHN trước khi gửi lại.');
            if (!in_array($shipment->status,['PICKED_UP','DELIVERY_FAILED'])) $this->fail('GHN chỉ nhận chuyển hoàn ở một số mốc trong mạng lưới. Nếu đang giao, cần hãng hỗ trợ dừng giao trước.');
            DB::transaction(function () use ($shipment) {
                $order=Order::whereKey($shipment->order_id)->lockForUpdate()->firstOrFail();
                if ($order->cancellation?->status!=='REQUESTED' && !OrderReturn::where('order_id',$order->order_id)->where('reason','NOT_RECEIVED')->where('status','REQUESTED')->exists()) $this->fail('Hồ sơ đã đổi trạng thái. Chưa gửi yêu cầu chuyển hoàn.');
                $shipment->update(['operation'=>'RETURN_REQUESTED']);
            },3);
            $result=$this->ghn->request('POST','/v2/switch-status/return',['order_codes'=>[$shipment->carrier_code]]);
            $row=collect($result)->firstWhere('order_code',$shipment->carrier_code);
            if (($row['result']??null)!==true) { $shipment->update(['operation'=>null,'last_error'=>'GHN chưa chấp nhận chuyển hoàn ở trạng thái hiện tại. Tiếp tục theo dõi hoặc liên hệ hãng.']); $this->fail('GHN chưa chấp nhận chuyển hoàn. Đơn mua chưa được hủy và chưa phát sinh hoàn tiền.'); }
            return $this->sync($shipment);
        } finally { $lock->release(); }
    }
    public function simulate(CarrierShipment $shipment,int $code):CarrierShipment
    {
        $this->guard();abort_unless($shipment->mode==='demo',422,'Không mô phỏng trạng thái trên vận đơn GHTK staging.');$shipment->refresh();
        $next=['CREATED'=>[2,-1],'ACCEPTED'=>[3,-1],'PICKED_UP'=>[4,20],'DELIVERING'=>[5,9,10,20],'DELIVERY_FAILED'=>[4,20],'DELIVERY_DELAYED'=>[4,20],'DELIVERED'=>[6],'RETURNING'=>[21],'RETURNED'=>[11]];
        if(!in_array($code,$next[$shipment->status]??[],true))$this->fail('Bước mô phỏng không phù hợp trạng thái hiện tại.');
        return $this->apply($shipment,$code,now()->toIso8601String(),'DEMO',$shipment->cod_amount,'Thao tác mô phỏng của quản trị');
    }
    private function syncGhn(CarrierShipment $s):CarrierShipment
    {
        $quote=ShippingQuote::find($s->order->shipping_quote_id);
        if(!$quote||(string)($quote->details['origin']['shop_id']??'')!==(string)config('shipping.ghn_shop_id'))$this->fail('Kho GHN staging đã thay đổi. Khôi phục đúng Shop ID của vận đơn trước khi đồng bộ.');
        $r=$this->ghn->request('GET',$s->carrier_code?'/v2/shipping-order/detail':'/v2/shipping-order/detail-by-client-code',
            $s->carrier_code?['order_code'=>$s->carrier_code]:['client_order_code'=>$s->partner_reference]);
        $referenceMatches=($r['client_order_code']??'')===$s->partner_reference;
        // GHN clears client_order_code after cancel. Only accept this for a previously known carrier code.
        if($s->carrier_code&&($r['order_code']??'')===$s->carrier_code&&($r['status']??'')==='cancel'&&empty($r['client_order_code']))$referenceMatches=true;
        if((string)($r['shop_id']??'')!==(string)$quote->details['origin']['shop_id']||!$referenceMatches||empty($r['order_code'])||($s->carrier_code&&$s->carrier_code!==$r['order_code']))$this->fail('Kết quả GHN không khớp kho, mã tham chiếu hoặc vận đơn ReLoop.');
        $map=['ready_to_pick'=>1,'picking'=>12,'money_collect_picking'=>12,'picked'=>3,'storing'=>3,'sorting'=>3,'transporting'=>3,'delivering'=>4,'money_collect_delivering'=>4,'delivered'=>5,'delivery_fail'=>9,'waiting_to_return'=>20,'return'=>20,'return_transporting'=>20,'return_sorting'=>20,'returning'=>20,'return_fail'=>20,'returned'=>21,'cancel'=>-1,'exception'=>13,'lost'=>13,'damage'=>13,'scrap'=>13];
        if(!isset($map[$r['status']??'']))$this->fail('Trạng thái GHN chưa được hỗ trợ. Cần đối chiếu với hãng.');
        if(!is_int($r['cod_amount']??null)||(int)$r['cod_amount']!==(int)$s->cod_amount)$this->fail('COD trên GHN không khớp đơn hàng. Chưa cập nhật giao nhận hoặc thanh toán.');
        $s->update(['carrier_code'=>$r['order_code'],'operation'=>$s->operation==='RETURN_REQUESTED'?'RETURN_REQUESTED':null]);
        $code=$map[$r['status']];$time=$r['updated_date']??null;
        if(!is_string($time))$this->fail('GHN chưa cung cấp thời gian cập nhật hợp lệ.');
        $s=$this->apply($s,$code,$time,'GHN_SYNC',(int)$r['cod_amount'],'GHN staging: '.$r['status']);
        // Delivered is not proof of a transfer of COD to the shop. Verify the carrier's detail API.
        if($code===5&&$s->cod_amount>0&&($r['is_cod_transferred']??false)===true&&!empty($r['cod_transfer_date'])){
            $at=Carbon::parse($r['cod_transfer_date'])->max(Carbon::parse($time))->toIso8601String();
            $s=$this->apply($s,6,$at,'GHN_SYNC',(int)$r['cod_amount'],'GHN staging đã đối soát COD thử nghiệm');
        }
        $s->update(['synced_at'=>now()]);return $s;
    }
    public function apply(CarrierShipment $shipment,int $code,string $time,string $source,int $cod,string $note):CarrierShipment
    {
        $this->guard();try{$at=Carbon::parse($time);}catch(\Throwable $e){$this->fail('Thời gian cập nhật vận đơn không hợp lệ.');}
        if($at->gt(now()->addMinutes(5)))$this->fail('Thời gian cập nhật vận đơn vượt quá thời gian hiện tại.');
        return DB::transaction(function()use($shipment,$code,$at,$source,$cod,$note){
            $order=Order::whereKey($shipment->order_id)->lockForUpdate()->firstOrFail();$s=CarrierShipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $status=self::STATES[$code]??'INFORMATIONAL';$terminal=in_array($s->status,['CANCELLED','RECONCILED','RETURN_RECONCILED','RETURNED']);
            $allowed=$status!=='INFORMATIONAL'&&(!$terminal||$status===$s->status||($s->status==='RETURNED'&&$code===11))&&(!$s->carrier_updated_at||$at->gte($s->carrier_updated_at));
            if(in_array($s->status,['DELIVERED','RECONCILED'])&&!in_array($code,[5,6]))$allowed=false;
            if($s->status==='RETURNING'&&!in_array($code,[20,21,11]))$allowed=false;
            $rank=['CREATED'=>1,'ACCEPTED'=>2,'PICKING_UP'=>2,'PICKUP_FAILED'=>2,'PICKUP_DELAYED'=>2,'PICKED_UP'=>3,'DELIVERING'=>4,'DELIVERY_FAILED'=>4,'DELIVERY_DELAYED'=>4,'DELIVERED'=>5,'RECONCILED'=>6];
            if(isset($rank[$s->status],$rank[$status])&&$rank[$status]<$rank[$s->status])$allowed=false;
            $dedupe=hash('sha256',$s->id.'|'.$code.'|'.$at->toIso8601String().'|'.$cod);
            if(CarrierEvent::where('dedupe_key',$dedupe)->exists())return $s;
            CarrierEvent::create(['shipment_id'=>$s->id,'dedupe_key'=>$dedupe,'carrier_status'=>$code,'status'=>$status,'source'=>$source,'note'=>mb_substr(strip_tags($note),0,500),'applied'=>$allowed,'occurred_at'=>$at]);
            if(!$allowed)return $s;
            $s->fill(['status'=>$status,'carrier_status'=>$code,'carrier_updated_at'=>$at,'synced_at'=>now(),'last_error'=>null]);
            if($code===-1)$s->operation=null;
            if(in_array($code,[20,21,11]))$s->operation=null;
            $fulfillment=OrderFulfillment::firstOrNew(['order_id'=>$order->order_id]);$a=$order->shipping_address;
            $fStatus=in_array($code,[5,6])?'DELIVERED':(in_array($code,[3,4,9,10,20,21,11,13])?'SHIPPED':($fulfillment->status??'UNFULFILLED'));
            $events=$fulfillment->events??[];$events[]=['status'=>$status,'note'=>$this->label($s->mode).': '.(self::LABELS[$status]??$status),'actor'=>'Vận chuyển thử nghiệm','at'=>$at->toIso8601String()];
            $fulfillment->fill(['status'=>$fStatus,'carrier'=>$this->label($s->mode),'tracking_code'=>$s->carrier_code,'recipient_name'=>$a['name']??'','recipient_phone'=>$a['phone']??'','delivery_address'=>implode(', ',array_filter([$a['address']??null,$a['ward']??null,$a['province']??null])),'events'=>array_slice($events,-100)])->save();
            if(in_array($code,[5,6]))foreach($order->items as $item){$item->listing->update(['status'=>'SOLD']);$item->listing->deviceUnit?->update(['physical_status'=>'SOLD','ownership_status'=>'CUSTOMER']);}
            if($code===6&&$s->cod_amount>0&&!$s->reconciled_at){
                if($cod!==(int)$s->cod_amount)$s->last_error='COD hãng báo không khớp tổng tiền; chưa ghi nhận thanh toán.';
                elseif(!in_array($order->status,['CANCELLED','REFUND_PENDING','REFUNDED'])){
                    $p=$order->payments()->firstOrFail();
                    if($p->status==='PENDING'){$p->update(['status'=>'PAID']);PaymentTransaction::firstOrCreate(['transaction_code'=>'TESTCOD-'.str_replace('-','',$s->id)],['payment_id'=>$p->payment_id,'provider'=>match($s->mode){'demo'=>'COD_TEST','ghn_staging'=>'GHN_STAGING_COD',default=>'GHTK_STAGING_COD'},'amount'=>$s->cod_amount,'status'=>'SUCCESS']);$order->update(['status'=>'PAID']);Reservation::where('order_id',$order->order_id)->where('status','CONFIRMED')->update(['status'=>'COMPLETED']);}
                    $s->reconciled_at=now();
                }
            }
            $s->save();return $s;
        },3);
    }
    public function present(CarrierShipment $s):array
    {
        return $s->only(['id','order_id','trade_request_id','order_return_id','direction','attempt','mode','partner_reference','carrier_code','status','operation','cod_amount','quoted_fee','actual_fee','parcel','last_error','synced_at','reconciled_at'])+['webhook_received_at'=>Cache::get('ghn-staging:webhook:'.$s->id)['received_at']??null,'status_label'=>self::LABELS[$s->status]??$s->status,'events'=>$s->events()->latest('occurred_at')->limit(80)->get(['id','status','carrier_status','source','note','applied','occurred_at'])->map(fn($e)=>$e->toArray()+['status_label'=>self::LABELS[$e->status]??'Thông báo từ hãng'])];
    }
}
