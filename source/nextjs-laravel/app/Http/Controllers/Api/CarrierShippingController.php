<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{CarrierShipment,Order};
use App\Services\{CarrierShippingService,GhtkStagingGateway,GhnStagingGateway};
use Illuminate\Http\Request;

class CarrierShippingController extends Controller
{
    private function shipment(Request $r,string $id):CarrierShipment
    {
        $s=CarrierShipment::with(['order','tradeRequest','orderReturn'])->findOrFail($id);abort_unless($r->user()->hasRole('ADMIN')||$s->order?->buyer_id===$r->user()->user_id||$s->tradeRequest?->user_id===$r->user()->user_id||$s->orderReturn?->user_id===$r->user()->user_id,403);return $s;
    }
    public function options(CarrierShippingService $service){return $this->successResponse($service->options());}
    public function quote(Request $r,CarrierShippingService $service)
    {
        $data=$r->validate(['listing_ids'=>'required|array|min:1|max:20','listing_ids.*'=>'required|uuid|distinct|exists:listings,listing_id','shipping_address'=>'required|array:name,phone,province,ward,address,province_id,ward_id',
            'shipping_address.province_id'=>'nullable|integer|min:1','shipping_address.ward_id'=>'nullable|integer|min:1',
            'shipping_address.name'=>'required|string|min:2|max:120','shipping_address.phone'=>['required','regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/'],
            'shipping_address.province'=>'required|string|min:2|max:120','shipping_address.ward'=>'required|string|min:2|max:120','shipping_address.address'=>'required|string|min:5|max:500']);
        return $this->successResponse($service->quoteView($service->quote($r->user(),$data)));
    }
    public function order(Request $r,string $id,CarrierShippingService $service)
    {
        $o=Order::findOrFail($id);abort_unless($r->user()->hasRole('ADMIN')||$o->buyer_id===$r->user()->user_id,403);
        $s=CarrierShipment::where('order_id',$id)->first();
        $q=$o->shipping_quote_id?\App\Models\ShippingQuote::find($o->shipping_quote_id):null;
        return $this->successResponse(['connection'=>$service->options(),'shipment'=>$s?$service->present($s):null,'can_request_return'=>$s?->mode==='ghn_staging' && ($o->cancellation?->status==='REQUESTED' || \App\Models\OrderReturn::where('order_id',$id)->where('reason','NOT_RECEIVED')->where('status','REQUESTED')->exists()),'parcel'=>$q?->details['parcel']??['weight_g'=>1000,'length_cm'=>35,'width_cm'=>25,'height_cm'=>15,'estimated'=>true]]);
    }
    public function create(Request $r,string $id,CarrierShippingService $service)
    {
        $data=$r->validate(['weight_g'=>'required|integer|min:100|max:20000','length_cm'=>'required|integer|min:1|max:150','width_cm'=>'required|integer|min:1|max:150','height_cm'=>'required|integer|min:1|max:150','confirmed'=>'accepted']);
        return $this->successResponse($service->present($service->create($r->user(),$id,$data)));
    }
    public function sync(Request $r,string $id,CarrierShippingService $service){return $this->successResponse($service->present($service->sync($this->shipment($r,$id))));}
    public function cancel(Request $r,string $id,CarrierShippingService $service){$r->validate(['confirmed'=>'accepted']);return $this->successResponse($service->present($service->cancel($this->shipment($r,$id))));}
    public function requestReturn(Request $r,string $id,CarrierShippingService $service){$r->validate(['confirmed'=>'required|accepted']);return $this->successResponse($service->present($service->requestReturn($this->shipment($r,$id))));}
    public function simulate(Request $r,string $id,CarrierShippingService $service){$data=$r->validate(['status_id'=>'required|integer']);return $this->successResponse($service->present($service->simulate($this->shipment($r,$id),$data['status_id'])));}
    public function check(GhtkStagingGateway $gateway,GhnStagingGateway $ghn,CarrierShippingService $service)
    {
        $o=$service->options();abort_unless($o['enabled']&&$o['ready'],422,'Thiếu cấu hình hãng vận chuyển staging. Với GHN, điền GHN_STAGING_TOKEN và GHN_STAGING_SHOP_ID trong .env.');
        if($o['mode']==='ghn_staging')return $this->successResponse(['mode'=>$o['mode'],'checked_at'=>now()->toIso8601String(),'shop'=>$ghn->shop(true),'message'=>'Đã xác thực kho GHN staging. Không tạo vận đơn.']);
        if($o['mode']==='ghtk_staging')$gateway->request('GET','/services/authenticated');
        return $this->successResponse(['mode'=>$o['mode'],'checked_at'=>now()->toIso8601String(),'message'=>$o['demo']?'Mô phỏng nội bộ sẵn sàng; chưa kết nối GHTK.':'GHTK staging đã xác thực tài khoản.']);
    }
    public function addresses(Request $r,GhnStagingGateway $ghn)
    {
        abort_unless(config('shipping.mode')==='ghn_staging',404);
        $data=$r->validate(['province_id'=>'nullable|integer|min:1']);
        return $this->successResponse($ghn->addresses(isset($data['province_id'])?(int)$data['province_id']:null));
    }
    public function ghnHealth(){return $this->successResponse(['service'=>'ReLoop GHN staging webhook','mode'=>'ghn_staging','method'=>'POST']);}
    public function ghnWebhook(Request $r,CarrierShippingService $service)
    {
        abort_unless(app()->environment(['local','testing']),404);
        $secret=(string)config('shipping.ghn_webhook_secret');$provided=$r->header('X-GHN-Webhook-Secret');
        abort_unless(strlen($secret)>=32&&is_string($provided)&&hash_equals($secret,$provided),401);
        abort_if(strlen($r->getContent())>65536,413);
        $data=$r->validate(['ShopID'=>'required|integer|min:1','OrderCode'=>'required|string|max:150','ClientOrderCode'=>'nullable|string|max:100']);
        abort_unless((string)$data['ShopID']===(string)config('shipping.ghn_shop_id'),403);
        $s=CarrierShipment::where('mode','ghn_staging')->where('carrier_code',$data['OrderCode'])->first();
        if($s&&filled($data['ClientOrderCode']??null))abort_unless($s->partner_reference===$data['ClientOrderCode'],409);
        if(!$s){abort_unless(filled($data['ClientOrderCode']??null),404);$s=CarrierShipment::where('mode','ghn_staging')->where('partner_reference',$data['ClientOrderCode'])->firstOrFail();}
        abort_unless(!$s->carrier_code||$s->carrier_code===$data['OrderCode'],409);
        // Ignore claimed status, amounts and recipient details. Re-read the authenticated GHN API.
        $lock=\Illuminate\Support\Facades\Cache::lock($s->lockKey(),45);
        abort_unless($lock->get(),503,'Đang xử lý vận đơn, vui lòng gửi lại.');
        try{
            $synced=$service->sync($s);
            // Store only a short-lived receipt marker, never webhook headers or raw customer payloads.
            \Illuminate\Support\Facades\Cache::put('ghn-staging:webhook:'.$s->id,['received_at'=>now()->toIso8601String(),'status'=>$synced->status],now()->addDay());
        }finally{$lock->release();}
        return $this->successResponse(['received'=>true]);
    }
    public function labelUrl(Request $r,string $id,GhnStagingGateway $ghn)
    {
        $s=$this->shipment($r,$id);abort_unless($s->mode==='ghn_staging'&&$s->carrier_code,422);
        $reverse=$s->trade_request_id||$s->order_return_id;
        $quote=\App\Models\ShippingQuote::find($reverse?$s->shipping_quote_id:$s->order->shipping_quote_id);
        abort_unless($quote&&(string)($reverse?($quote->details['shop_id']??''):($quote->details['origin']['shop_id']??''))===(string)config('shipping.ghn_shop_id'),422,'Kho GHN staging đã thay đổi.');
        return $this->successResponse(['url'=>$ghn->labelUrl($s->carrier_code)]);
    }
    public function webhook(Request $r,CarrierShippingService $service)
    {
        abort_unless(app()->environment(['local','testing'])&&filled(config('shipping.webhook_secret'))&&is_string($r->query('hash'))&&hash_equals(config('shipping.webhook_secret'),$r->query('hash')),403);
        $data=$r->validate(['label_id'=>'required|string|max:150','partner_id'=>'required|string|max:100']);
        $s=CarrierShipment::where('mode','ghtk_staging')->where('carrier_code',$data['label_id'])->where('partner_reference',$data['partner_id'])->first();
        // A callback may arrive before the create response; only a known partner reference can be recovered.
        if(!$s)$s=CarrierShipment::where('mode','ghtk_staging')->whereNull('carrier_code')->where('partner_reference',$data['partner_id'])->firstOrFail();
        $service->sync($s);return $this->successResponse(null);
    }
    public function label(Request $r,string $id,GhtkStagingGateway $gateway)
    {
        abort_unless(app()->environment(['local','testing']),404);$s=$this->shipment($r,$id);abort_unless($s->carrier_code,422,'Chưa có mã vận đơn.');
        abort_if($s->mode==='ghn_staging',422,'Dùng chức năng In nhãn GHN staging để mở nhãn đúng đơn vị vận chuyển.');
        if($s->mode==='demo')return response()->view('shipping.demo-label',['shipment'=>$s,'order'=>$s->order])->header('Cache-Control','private, no-store');
        return response($gateway->label($s->carrier_code),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="reloop-staging-label.pdf"','Cache-Control'=>'private, no-store']);
    }
}
