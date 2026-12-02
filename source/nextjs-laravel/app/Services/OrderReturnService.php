<?php
namespace App\Services;

use App\Models\{Order, OrderItem, OrderReturn, CarrierShipment, CustomerRefund};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReturnService
{
    private function fail(string $message): never { throw ValidationException::withMessages(['return'=>[$message]]); }
    public function locked(string $id): OrderReturn
    {
        $found=OrderReturn::findOrFail($id);
        Order::whereKey($found->order_id)->lockForUpdate()->firstOrFail();
        return OrderReturn::whereKey($id)->lockForUpdate()->firstOrFail();
    }
    public function deliveredAt(Order $order): ?Carbon
    {
        $f=$order->fulfillment;
        foreach ($f?->events??[] as $event) if (in_array($event['status']??'', ['DELIVERED','RECONCILED']) && !empty($event['at'])) return Carbon::parse($event['at']);
        if ($f?->status==='DELIVERED') return Carbon::parse($f->created_at);
        if (in_array($order->status,['DELIVERED','COMPLETED'])) return Carbon::parse($order->created_at);
        return null;
    }
    public function policy(Order $order): array
    {
        $at=$this->deliveredAt($order); $until=$at?->copy()->addDays(config('after_sales.request_days'));
        $open=!in_array($order->status,['CANCELLED','EXPIRED','PENDING_PAYMENT','REFUNDED']) && !in_array($order->cancellation?->status,['REQUESTED','APPROVED']);
        return ['delivered_at'=>$at?->toIso8601String(),'request_until'=>$until?->toIso8601String(),'request_days'=>config('after_sales.request_days'),'ship_days'=>config('after_sales.ship_days'),
            'can_return'=>$open && $until && now()->lte($until),'can_report_missing'=>$open && !$at && ($order->fulfillment?->status==='SHIPPED'||$order->status==='SHIPPED'),
            'cases'=>OrderReturn::where('order_id',$order->order_id)->whereNotIn('status',['REJECTED','CANCELLED'])->get(['return_id','listing_id','status'])->toArray()];
    }
    public function create(string $userId, array $data, array $files): OrderReturn
    {
        return DB::transaction(function () use ($userId,$data,$files) {
            $order=Order::where('buyer_id',$userId)->whereKey($data['order_id'])->lockForUpdate()->firstOrFail();
            if ($order->cancellation && in_array($order->cancellation->status,['REQUESTED','APPROVED'])) $this->fail('Đơn đang xử lý hủy, không mở đồng thời trả hàng.');
            if (in_array($order->status,['PENDING_PAYMENT','CANCELLED','EXPIRED','REFUNDED'])) $this->fail('Đơn không đủ điều kiện trả hàng.');
            $policy=$this->policy($order);
            if ($data['reason']==='NOT_RECEIVED') {
                if (!$policy['can_report_missing']) $this->fail('Chỉ báo chưa nhận hàng cho đơn đã bàn giao vận chuyển và chưa xác nhận giao thành công. Nếu hãng báo giao nhưng bạn chưa nhận, hãy mở Khiếu nại để đối soát.');
                if ($data['requested_resolution']!=='REFUND_ONLY') $this->fail('Chưa nhận hàng: chọn đề nghị hoàn tiền, không tạo kiện trả hàng.');
            } elseif (!$policy['can_return']) $this->fail('Trả hàng áp dụng trong '.config('after_sales.request_days').' ngày từ lúc giao thành công. Đơn chưa giao dùng hủy đơn; quá hạn hãy liên hệ hỗ trợ/bảo hành.');
            $item=OrderItem::where('order_id',$order->order_id)->where('listing_id',$data['listing_id'])->firstOrFail();
            if (OrderReturn::where('order_id',$order->order_id)->where('listing_id',$item->listing_id)->whereNotIn('status',['CANCELLED','REJECTED'])->exists()) $this->fail('Thiết bị đã có yêu cầu đang xử lý hoặc đã hoàn tiền.');
            $case=OrderReturn::create(['order_id'=>$order->order_id,'user_id'=>$userId,'listing_id'=>$item->listing_id,'reason'=>$data['reason'],'description'=>$data['description'],
                'requested_resolution'=>$data['requested_resolution'],'status'=>'REQUESTED','refund_amount'=>(int)($item->unit_price??$item->price_at_purchase)-(int)$item->wallet_applied,
                'wallet_refund_amount'=>(int)$item->wallet_applied,'evidence_files'=>$files,'review_due_at'=>now()->addDays(config('after_sales.review_days'))]);
            $this->event($case,'Đã tiếp nhận. Giữ lại máy và phụ kiện; chưa gửi trả trước khi có hướng dẫn.');
            return $case->load(['events','listing']);
        },3);
    }
    public function review(string $id, string $decision, string $note, array $verification = []): OrderReturn
    {
        return DB::transaction(function () use ($id,$decision,$note,$verification) {
            $case=$this->locked($id); $this->expect($case,['REQUESTED']);
            if ($case->evidence_request) $this->fail('Đang chờ khách bổ sung bằng chứng.');
            if ($case->reason==='NOT_RECEIVED' && $decision==='APPROVE_RETURN') $this->fail('Khách chưa nhận hàng, không yêu cầu tạo kiện trả hàng.');
            if ($case->reason==='NOT_RECEIVED' && $decision==='REFUND_ONLY') {
                if (empty($verification['confirmed_no_delivery']) || empty($verification['carrier_reference'])) $this->fail('Cần xác nhận hãng đã xử lý không giao hàng và mã đối soát để tránh vừa hoàn tiền vừa tiếp tục giao.');
                if (CarrierShipment::where('order_id',$case->order_id)->whereNotIn('status',['CANCELLED','RETURNED','RETURN_RECONCILED','COMPENSATION'])->exists()) $this->fail('Vận đơn vẫn có thể giao đến khách. Xử lý dừng giao/thất lạc với hãng trước khi duyệt hoàn.');
                $note.=' · Đối soát không giao: '.$verification['carrier_reference'];
            }
            $item=$case->order->items()->where('listing_id',$case->listing_id)->firstOrFail();
            // Allocate net outbound shipping deterministically across items, preserving each VND.
            $net=max(0,(int)$case->order->shipping_fee-(int)$case->order->shipping_discount);
            $items=$case->order->items()->orderBy('order_item_id')->get(); $subtotal=(int)$items->sum(fn($i)=>(int)($i->unit_price??$i->price_at_purchase));
            $shares=[]; $remaining=$net;
            foreach ($items as $i) { $share=$subtotal>0?intdiv($net*(int)($i->unit_price??$i->price_at_purchase),$subtotal):0; $shares[$i->listing_id]=$share; $remaining-=$share; }
            if ($items->isNotEmpty()) $shares[$items->first()->listing_id]+=$remaining;
            $shipping=($decision==='APPROVE_RETURN'||($decision==='REFUND_ONLY'&&$case->reason==='NOT_RECEIVED'))?($shares[$case->listing_id]??0):0;
            $case->update(['shipping_refund_amount'=>$shipping,'refund_amount'=>(int)($item->unit_price??$item->price_at_purchase)-(int)$item->wallet_applied+$shipping]);
            $status=match($decision){'APPROVE_RETURN'=>'APPROVED','REFUND_ONLY'=>'REFUND_PENDING','REJECT'=>'REJECTED'};
            $case->update(['status'=>$status,'approved_resolution'=>$decision==='REJECT'?null:($decision==='REFUND_ONLY'?'REFUND_ONLY':'RETURN_REFUND'),'review_note'=>$note,
                'ship_by'=>$decision==='APPROVE_RETURN'?now()->addDays(config('after_sales.ship_days')):null]);
            $this->event($case,$note); app(CustomerRefundService::class)->ensure($case);
            return $case->load(['events','listing']);
        },3);
    }
    public function requestEvidence(string $id, string $note): OrderReturn
    {
        return DB::transaction(function () use ($id,$note) { $case=$this->locked($id); $this->expect($case,['REQUESTED','INSPECTION_REVIEW']); $case->update(['evidence_request'=>$note]); $this->event($case,'Cần bổ sung bằng chứng: '.$note); return $case; },3);
    }
    public function addEvidence(string $id, string $userId, array $files, string $note): OrderReturn
    {
        return DB::transaction(function () use ($id,$userId,$files,$note) {
            $case=$this->locked($id); abort_unless($case->user_id===$userId,403); $this->expect($case,['REQUESTED','INSPECTION_REVIEW']);
            if (count($case->evidence_files??[])+count($files)>10) $this->fail('Tối đa 10 tệp bằng chứng cho một hồ sơ.');
            $case->update(['evidence_files'=>array_merge($case->evidence_files??[],$files),'evidence_request'=>null]); $this->event($case,'Khách bổ sung bằng chứng: '.$note); return $case;
        },3);
    }
    public function extend(string $id, string $note): OrderReturn
    {
        return DB::transaction(function () use ($id,$note) { $case=$this->locked($id); $this->expect($case,['APPROVED','AWAITING_SHIPMENT']); $case->update(['ship_by'=>now()->addDays(config('after_sales.ship_days'))]); $this->event($case,'Gia hạn gửi trả: '.$note); return $case; },3);
    }
    public function assertShippingDeadline(OrderReturn $case): void
    {
        if ($case->ship_by && $case->ship_by->isPast()) $this->fail('Đã quá hạn gửi trả. Liên hệ hỗ trợ để xét gia hạn; hồ sơ chưa tự đóng và chưa phát sinh hoàn tiền.');
    }
    public function shipment(string $id, string $userId, array $data): OrderReturn
    {
        return DB::transaction(function () use ($id,$userId,$data) {
            $case=$this->locked($id); abort_unless($case->user_id===$userId,403); $this->expect($case,['APPROVED']); $this->assertShippingDeadline($case);
            if ($data['pickup_method']==='DOOR_TO_DOOR_PICKUP' && config('shipping.mode')==='ghn_staging') $this->fail('Xác nhận địa chỉ tỉnh/thành và phường/xã ở mục GHN để lấy hàng tại nhà.');
            $case->update(['status'=>'AWAITING_SHIPMENT','pickup_method'=>$data['pickup_method'],'pickup_address'=>$data['pickup_address']??null,'contact_name'=>$data['contact_name'],'contact_phone'=>$data['contact_phone'],
                'external_carrier'=>$data['external_carrier']??null,'external_tracking'=>$data['external_tracking']??null,'tracking_code'=>$case->tracking_code?:'RLT-RTN-'.strtoupper(Str::random(10))]);
            $this->event($case,'Đã ghi nhận phương thức gửi trả. Mã ReLoop là mã hồ sơ; vận đơn của hãng được theo dõi riêng.'); return $case->load(['events','listing']);
        },3);
    }
    public function inspect(string $id, array $data): OrderReturn
    {
        return DB::transaction(function () use ($id,$data) {
            $case=$this->locked($id); $this->expect($case,['RECEIVED','INSPECTION_REVIEW']);
            if ($case->evidence_request) $this->fail('Chờ khách bổ sung bằng chứng trước khi kết luận.');
            $known=$case->listing?->deviceUnit?->identifiers?->flatMap(fn($i)=>array_filter([$i->serial_number,$i->imei]))->all()??[];
            $normalize=fn($v)=>strtoupper(preg_replace('/[^a-zA-Z0-9]/','',$v));
            if ($data['result']==='PASS' && $known && !in_array($normalize($data['serial_reference']),array_map($normalize,$known))) $this->fail('Serial/IMEI không khớp thiết bị đã bán. Cần đối soát, không hoàn tiền.');
            $case->update(['inspection'=>collect($data)->only(['serial_reference','accessories','condition','result','note'])->all()+['at'=>now()->toIso8601String()], 'status'=>$data['result']==='PASS'?'REFUND_PENDING':'INSPECTION_REVIEW']);
            $this->event($case,$data['result']==='PASS'?'Kho xác nhận đúng thiết bị và phụ kiện, chấp nhận hoàn tiền. '.$data['note']:'Chưa đủ điều kiện hoàn, cần đối soát hoặc khiếu nại. '.$data['note']);
            app(CustomerRefundService::class)->ensure($case); return $case;
        },3);
    }
    public function updateStatus(string $id, string $status, string $note, ?string $reference): OrderReturn
    {
        return DB::transaction(function () use ($id,$status,$note,$reference) {
            $case=$this->locked($id);
            $from=match($status){'IN_TRANSIT'=>['AWAITING_SHIPMENT'],'RECEIVED'=>['IN_TRANSIT','WAREHOUSE_ARRIVED'],'REFUND_PENDING'=>['RECEIVED'],'REFUNDED'=>['REFUND_PENDING']}; $this->expect($case,$from);
            $active=CarrierShipment::where('order_return_id',$id)->whereNotIn('status',['CANCELLED'])->latest()->first();
            if ($status==='IN_TRANSIT' && ($active || $case->carrier_pickup_address)) $this->fail('Vận đơn GHN được cập nhật từ API của hãng. Không ghi đè bằng tay.');
            if ($status==='IN_TRANSIT' && $case->pickup_method==='DROP_OFF' && (!$case->external_carrier||!$case->external_tracking)) $this->fail('Cần tên hãng và mã vận đơn tự gửi thực tế.');
            if ($status==='RECEIVED' && $active?->status!=='DELIVERED' && $active) $this->fail('GHN chưa xác nhận giao đến kho.');
            if ($status==='REFUND_PENDING') $this->fail('Cần nhập biên bản kiểm tra serial/IMEI, phụ kiện và tình trạng qua chức năng Kiểm tra hàng hoàn.');
            if ($status==='REFUNDED') app(CustomerRefundService::class)->assertCompleted($case,$reference);
            $case->update(['status'=>$status,'refund_reference'=>$status==='REFUNDED'?$reference:$case->refund_reference,'received_at'=>$status==='RECEIVED'?now():$case->received_at]);
            if ($status==='RECEIVED') $case->listing?->deviceUnit?->update(['physical_status'=>'RETURN_INSPECTION']);
            if ($status==='REFUNDED') {
                app(WalletCheckoutService::class)->refund($case->order,'return:'.$id,(int)$case->wallet_refund_amount);
                if ($case->approved_resolution==='RETURN_REFUND') $case->listing?->deviceUnit?->update(['ownership_status'=>'COMPANY','physical_status'=>'PENDING_INSPECTION']);
                foreach (\App\Models\Dispute::where('order_return_id',$id)->where('status','IN_REVIEW')->get() as $dispute) { $dispute->update(['status'=>'RESOLVED','active_key'=>null,'resolved_at'=>now()]); DB::afterCommit(fn()=>SupportRealtime::emit(new \App\Events\DisputeUpdated($dispute->dispute_id))); }
            }
            $this->event($case,$note); return $case->load(['events','listing']);
        },3);
    }
    public function cancel(string $id, string $userId): OrderReturn
    {
        return DB::transaction(function () use ($id,$userId) {
            $case=$this->locked($id); abort_unless($case->user_id===$userId,403); $this->expect($case,['REQUESTED','APPROVED','AWAITING_SHIPMENT']);
            if (CarrierShipment::where('order_return_id',$id)->whereNotIn('status',['CANCELLED'])->exists()) $this->fail('Cần hãng xác nhận hủy vận đơn trước khi hủy yêu cầu trả hàng.');
            if ($case->external_tracking) $this->fail('Đã khai báo kiện tự gửi. Liên hệ hỗ trợ để xác minh trước khi đóng hồ sơ.');
            $case->update(['status'=>'CANCELLED']); $this->event($case,'Khách đã hủy yêu cầu trước khi bàn giao hàng.'); return $case->load(['events','listing']);
        },3);
    }
    private function expect(OrderReturn $case, array $statuses): void
    {
        if (!in_array($case->status,$statuses)) $this->fail('Hồ sơ đã đổi trạng thái. Tải lại trước khi tiếp tục.');
    }
    public function event(OrderReturn $case, string $note): void
    {
        $event=$case->events()->create(['status'=>$case->status,'note'=>$note]);
        app(AfterSalesMailService::class)->notify('return:'.$event->event_id,$case->order,'Cập nhật trả hàng / hoàn tiền',$note,'/returns/'.$case->return_id);
    }
}
