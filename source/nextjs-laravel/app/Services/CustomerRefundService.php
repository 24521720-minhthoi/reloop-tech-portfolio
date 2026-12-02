<?php
namespace App\Services;

use App\Models\{CustomerRefund, Order, OrderReturn, OrderCancellation, Payout, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Bank transfers are executed by a human; this ledger never calls an outbound payment API. */
class CustomerRefundService
{
    private function fail(string $message): never { throw ValidationException::withMessages(['refund'=>[$message]]); }
    public function subject(string $kind, string $id): OrderReturn|OrderCancellation
    {
        return $kind === 'return' ? OrderReturn::findOrFail($id) : OrderCancellation::where('order_id', $id)->firstOrFail();
    }
    private function key(OrderReturn|OrderCancellation $case): array
    {
        return $case instanceof OrderReturn ? ['order_return_id'=>$case->return_id] : ['cancellation_id'=>$case->cancellation_id];
    }
    public function eligible(OrderReturn|OrderCancellation $case): bool
    {
        return $case instanceof OrderReturn ? $case->status === 'REFUND_PENDING' : $case->status === 'APPROVED' && $case->refund_status === 'PENDING' && $case->return_status !== 'RETURNING';
    }
    private function event(CustomerRefund $refund, string $action, string $note): void
    {
        $events=$refund->events??[]; $events[]=['action'=>$action,'note'=>$note,'at'=>now()->toIso8601String()]; $refund->update(['events'=>$events]);
    }
    public function ensure(OrderReturn|OrderCancellation $case): ?CustomerRefund
    {
        return DB::transaction(function () use ($case) {
            $order=Order::whereKey($case->order_id)->lockForUpdate()->firstOrFail(); $case->refresh();
            $existing=CustomerRefund::where($this->key($case))->first();
            if ($existing || !$this->eligible($case)) return $existing;
            $wallet=$case instanceof OrderReturn ? (int)$case->wallet_refund_amount : max(0,(int)$order->wallet_applied-(int)$order->walletEntries()->where('type','CHECKOUT_REFUND')->sum('amount'));
            return CustomerRefund::create($this->key($case)+['order_id'=>$order->order_id,'cash_amount'=>(int)$case->refund_amount,'wallet_amount'=>$wallet,'status'=>(int)$case->refund_amount>0?'WAITING_DETAILS':'READY','events'=>[]])->fresh();
        }, 3);
    }
    public function view(User $user, string $kind, string $id): array
    {
        $case=$this->subject($kind,$id); $admin=$user->hasRole('ADMIN'); abort_unless($admin || $case->user_id===$user->user_id,403);
        $refund=$this->ensure($case); if (!$refund) return ['refund'=>null,'message'=>'Khoản hoàn chưa đủ điều kiện. Theo dõi tiến trình hồ sơ trước.'];
        $mine=$refund->prepared_by===$user->user_id; $b=$refund->beneficiary;
        // Full beneficiary and QR are available only to the assigned, authenticated admin detail.
        $beneficiary=$b ? ['bank_bin'=>$b['bank_bin'],'bank_name'=>$b['bank_name'],'account_name'=>$b['account_name'],'account_masked'=>'****'.substr($b['account_number'],-4)] : null;
        if ($admin && $mine && $refund->status==='PROCESSING') $beneficiary=$b;
        return ['refund'=>$refund->only(['id','order_id','cash_amount','wallet_amount','status','details_version','bank_reference','completed_at','events']),
            'beneficiary'=>$beneficiary,'can_edit'=>!$admin&&in_array($refund->status,['WAITING_DETAILS','READY'])&&$refund->cash_amount>0,
            'can_prepare'=>$admin&&$refund->status==='READY','can_complete'=>$admin&&$mine&&$refund->status==='PROCESSING',
            'preparation_token'=>$admin&&$mine ? $refund->preparation_token : null,
            'qr_payload'=>$admin&&$mine&&$refund->status==='PROCESSING'&&$refund->cash_amount>0 ? VietQrPayload::make($b['bank_bin'],$b['account_number'],$refund->cash_amount,'RF'.substr(str_replace('-','',$refund->id),-20)) : null,
            'memo'=>'RF'.substr(str_replace('-','',$refund->id),-20),'pending_return'=>$case instanceof OrderCancellation && $case->return_status==='RETURNING'];
    }
    private function locked(string $kind, string $id): array
    {
        $case=$this->subject($kind,$id); $order=Order::whereKey($case->order_id)->lockForUpdate()->firstOrFail();
        $case=$case->newQuery()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();
        $refund=$this->ensure($case); if (!$refund) $this->fail('Hồ sơ chưa đủ điều kiện hoàn tiền.');
        return [$order,$case,CustomerRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail()];
    }
    public function save(User $buyer, string $kind, string $id, array $data): array
    {
        DB::transaction(function () use ($buyer,$kind,$id,$data) {
            [$order,$case,$r]=$this->locked($kind,$id); abort_unless($order->buyer_id===$buyer->user_id,403);
            if (!$this->eligible($case)||!in_array($r->status,['WAITING_DETAILS','READY'])||$r->cash_amount===0) $this->fail('Thông tin đã khóa hoặc hồ sơ không cần hoàn qua ngân hàng.');
            if ($r->details_version!==(int)$data['expected_version']) $this->fail('Thông tin vừa thay đổi. Tải lại trước khi lưu.');
            $bank=config('payouts.banks.'.$data['bank_bin']);
            $r->beneficiary=['bank_bin'=>$data['bank_bin'],'bank_name'=>$bank['name'],'account_number'=>$data['account_number'],'account_name'=>$data['account_name']];
            $r->details_version++; $r->status='READY'; $r->save();
            $this->event($r,'BENEFICIARY_SAVED','Khách xác nhận ngân hàng '.$bank['name'].' · ****'.substr($data['account_number'],-4).'.');
        },3);
        return $this->view($buyer,$kind,$id);
    }
    private function checkFunds(Order $order, CustomerRefund $r): void
    {
        $paid=(int)$order->payments()->whereIn('status',['PAID','REFUND_PENDING','REFUNDED'])->sum('total_amount');
        $already=(int)CustomerRefund::where('order_id',$order->order_id)->where('status','COMPLETED')->where('id','!=',$r->id)->sum('cash_amount');
        $legacy=(int)OrderReturn::where('order_id',$order->order_id)->where('status','REFUNDED')->whereNotIn('return_id',CustomerRefund::whereNotNull('order_return_id')->select('order_return_id'))->sum('refund_amount');
        $legacy+=(int)OrderCancellation::where('order_id',$order->order_id)->where('refund_status','REFUNDED')->whereNotIn('cancellation_id',CustomerRefund::whereNotNull('cancellation_id')->select('cancellation_id'))->sum('refund_amount');
        if ($r->cash_amount>max(0,min((int)$order->total_amount,$paid)-$already-$legacy)) $this->fail('Tiền hoàn vượt khoản đã xác minh thanh toán còn lại. Cần đối soát thu tiền/COD trước.');
    }
    public function prepare(User $admin, string $kind, string $id, array $data): array
    {
        abort_unless($admin->hasRole('ADMIN'),403);
        DB::transaction(function () use ($admin,$kind,$id,$data) {
            [$order,$case,$r]=$this->locked($kind,$id);
            if (!$this->eligible($case)) $this->fail('Hồ sơ đã đổi trạng thái.');
            if ($r->cash_amount!==(int)$case->refund_amount) $this->fail('Khoản tiền cần hoàn đã thay đổi. Liên hệ đối soát, không dùng QR cũ.');
            if ((int)$data['details_version']!==$r->details_version||(int)$data['cash_amount']!==$r->cash_amount||(int)$data['wallet_amount']!==$r->wallet_amount) $this->fail('Người nhận hoặc số tiền đã thay đổi. Kiểm tra lại trước khi tạo QR.');
            if ($r->status==='PROCESSING'&&$r->prepared_by===$admin->user_id) return;
            if ($r->status!=='READY'||($r->cash_amount>0&&!$r->beneficiary)) $this->fail('Khoản hoàn chưa sẵn sàng hoặc đang được nhân viên khác xử lý.');
            $this->checkFunds($order,$r);
            $r->update(['status'=>'PROCESSING','prepared_by'=>$admin->user_id,'preparation_token'=>(string)Str::uuid(),'prepared_at'=>now()]);
            $this->event($r,'PREPARED','Đã khóa người nhận và số tiền. Tạo QR chưa phải đã chuyển tiền.');
        },3);
        return $this->view($admin,$kind,$id);
    }
    public function reopen(User $admin, string $kind, string $id, array $data): array
    {
        DB::transaction(function () use ($admin,$kind,$id,$data) {
            [$order,$case,$r]=$this->locked($kind,$id); $this->checkToken($r,$admin,$data['preparation_token']);
            if ($r->status!=='PROCESSING') $this->fail('Khoản hoàn không còn được chuẩn bị.');
            $r->update(['status'=>'READY','prepared_by'=>null,'preparation_token'=>null,'prepared_at'=>null]);
            $this->event($r,'REOPENED','Nhân viên xác nhận chưa chuyển tiền: '.$data['note']);
        },3);
        return $this->view($admin,$kind,$id);
    }
    private function checkToken(CustomerRefund $r, User $admin, string $token): void
    {
        abort_unless($admin->hasRole('ADMIN'),403);
        if ($r->prepared_by!==$admin->user_id||!hash_equals((string)$r->preparation_token,$token)) $this->fail('Phiên đối soát không khớp người đang xử lý.');
    }
    public function complete(User $admin, string $kind, string $id, array $data): array
    {
        DB::transaction(function () use ($admin,$kind,$id,$data) {
            [$order,$case,$r]=$this->locked($kind,$id); $this->checkToken($r,$admin,$data['preparation_token']);
            $reference=$r->cash_amount>0 ? strtoupper(preg_replace('/\s+/','',trim($data['bank_reference']??''))) : 'WALLET-'.$r->id;
            if ($r->status==='COMPLETED'&&$reference===$r->bank_reference) return;
            if ($r->status!=='PROCESSING'||!$this->eligible($case)) $this->fail('Khoản hoàn đã đổi trạng thái, không chuyển thêm tiền.');
            if ($r->cash_amount!==(int)$case->refund_amount) $this->fail('Số tiền trong hồ sơ đã thay đổi, cần kiểm tra trước khi hoàn.');
            if ($r->cash_amount>0 && strlen($reference)<3) $this->fail('Cần mã giao dịch ngân hàng đã thực hiện.');
            $this->checkFunds($order,$r);
            if (CustomerRefund::where('bank_reference',$reference)->where('id','!=',$r->id)->exists()
                || OrderReturn::where('refund_reference',$reference)->exists() || OrderCancellation::where('refund_reference',$reference)->exists()
                || Payout::where('payment_reference',$reference)->exists()) $this->fail('Mã giao dịch đã được dùng đối soát. Không ghi nhận hoàn lần nữa.');
            $r->update(['status'=>'COMPLETED','bank_reference'=>$reference,'completed_at'=>now()]);
            if ($case instanceof OrderReturn) app(OrderReturnService::class)->updateStatus($case->return_id,'REFUNDED',$data['note'],$reference);
            else app(OrderCancellationService::class)->refund($admin,$case->order_id,['refund_reference'=>$reference,'note'=>$data['note']]);
            $this->event($r,'COMPLETED','Đã đối soát tiền ngân hàng và hoàn phần ví theo nguồn thanh toán.');
        },3);
        return $this->view($admin,$kind,$id);
    }
    public function assertCompleted(OrderReturn|OrderCancellation $case, ?string $reference): void
    {
        if (!CustomerRefund::where($this->key($case))->where('status','COMPLETED')->where('bank_reference',$reference)->exists()) $this->fail('Dùng quy trình khóa người nhận, tạo QR và đối soát hoàn tiền. Không xác nhận bằng mã giao dịch đơn lẻ.');
    }
}
