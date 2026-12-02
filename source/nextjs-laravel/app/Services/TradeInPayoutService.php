<?php

namespace App\Services;

use App\Models\{Payout, TradeInRequest, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TradeInPayoutService
{
    private function fail(string $message): never { throw ValidationException::withMessages(['payout' => [$message]]); }
    public function forTrade(string $id): ?Payout
    {
        return Payout::whereHas('acquisition.valuation', fn ($q) => $q->where('request_id', $id))->latest()->first();
    }
    public function event(TradeInRequest $trade, User|string $actor, string $action, string $note, ?Payout $payout = null): void
    {
        DB::table('trade_in_payout_events')->insert(['request_id'=>$trade->request_id, 'payout_id'=>$payout?->payout_id,
            'actor_id'=>$actor instanceof User ? $actor->user_id : $actor, 'action'=>$action, 'note'=>$note, 'created_at'=>now()]);
        DB::afterCommit(fn () => SupportRealtime::emit(new \App\Events\TradeInQuoteUpdated($trade->request_id)));
    }
    public function seller(User $seller, string $id): array
    {
        $trade = TradeInRequest::where('user_id', $seller->user_id)->findOrFail($id);
        $payout = $this->forTrade($id);
        return ['request_id'=>$id, 'details'=>$trade->payout_details, 'details_version'=>(int)$trade->payout_details_version,
            'can_edit'=>!in_array($trade->status, ['REJECTED','CANCELLED','RETURNED','PAID_OUT','COMPLETED'], true) && (!$payout || $payout->status === 'PENDING'),
            'payout'=>$payout?->only(['payout_id','amount','status','payment_reference','paid_at','prepared_at','email_status']),
            'events'=>DB::table('trade_in_payout_events')->where('request_id',$id)->orderBy('id')->get(['action','note','created_at'])->map(fn ($e) => ['action'=>$e->action,'note'=>$e->note,'created_at'=>\Illuminate\Support\Carbon::parse($e->created_at, config('app.timezone'))->toIso8601String()]),
            'mail_preview_url'=>app()->environment('local') ? config('checkout.mail_preview_url') : null];
    }
    public function save(User $seller, string $id, array $data): array
    {
        DB::transaction(function () use ($seller, $id, $data) {
            $trade = TradeInRequest::where('user_id',$seller->user_id)->whereKey($id)->lockForUpdate()->firstOrFail();
            $found = $this->forTrade($id); $payout = $found ? Payout::whereKey($found->payout_id)->lockForUpdate()->firstOrFail() : null;
            if (in_array($trade->status,['REJECTED','CANCELLED','RETURNED','PAID_OUT','COMPLETED'],true) || ($payout && $payout->status !== 'PENDING')) $this->fail('Thông tin nhận tiền đã khóa hoặc hồ sơ không còn chi trả. Liên hệ hỗ trợ nếu có sai sót.');
            if ((int)$trade->payout_details_version !== (int)$data['expected_version']) $this->fail('Thông tin nhận tiền đã thay đổi. Tải lại và kiểm tra trước khi lưu.');
            $bank = config('payouts.banks.'.$data['bank_bin']);
            $details = ['method'=>'BANK_TRANSFER','bank_bin'=>$data['bank_bin'],'bank_name'=>$bank['name'],
                'account_number'=>$data['account_number'],'account_name'=>$data['account_name'],'confirmed_at'=>now()->toIso8601String()];
            $version = (int)$trade->payout_details_version + 1;
            $trade->payout_details = $details; $trade->payout_details_version = $version; $trade->save();
            if ($payout) $payout->update(['beneficiary'=>$details,'details_version'=>$version]);
            $this->event($trade,$seller,'BENEFICIARY_UPDATED','Người bán xác nhận thông tin nhận tiền phiên bản '.$version.' · '.$bank['name'].' · ****'.substr($data['account_number'],-4).'.',$payout);
        },3);
        return $this->seller($seller,$id);
    }
    public function admin(User $admin, string $id): array
    {
        $payout = Payout::with('acquisition.valuation.inspection.tradeInRequest.user','acquisition.valuation.inspection.tradeInRequest.productModel')->findOrFail($id);
        $trade = $payout->acquisition->valuation->inspection->tradeInRequest;
        $mine = $payout->prepared_by === $admin->user_id;
        $canPrepare = $payout->status === 'PENDING' && filled($payout->beneficiary);
        $canReconcile = $payout->status === 'PROCESSING' && $mine;
        $memo = 'RP'.substr(str_replace('-','',$payout->payout_id),-20);
        return ['payout'=>$payout, 'beneficiary'=>$payout->beneficiary, 'can_prepare'=>$canPrepare,
            'can_reconcile'=>$canReconcile, 'prepared_by_name'=>$payout->prepared_by ? User::find($payout->prepared_by)?->full_name : null,
            'preparation_token'=>$canReconcile || ($payout->status === 'PAID_OUT' && $mine) ? $payout->preparation_token : null,
            'transfer_reference'=>$memo, 'qr_code'=>$canReconcile ? VietQrPayload::make($payout->beneficiary['bank_bin'],$payout->beneficiary['account_number'],(int)$payout->amount,$memo) : null,
            'missing_details'=>!filled($payout->beneficiary), 'events'=>DB::table('trade_in_payout_events')->where('request_id',$trade->request_id)->orderBy('id')->get(['action','note','created_at'])->map(fn ($e) => ['action'=>$e->action,'note'=>$e->note,'created_at'=>\Illuminate\Support\Carbon::parse($e->created_at,config('app.timezone'))->toIso8601String()])];
    }
    public function prepare(User $admin, string $id, array $data): array
    {
        DB::transaction(function () use ($admin,$id,$data) {
            $found = Payout::with('acquisition.valuation')->findOrFail($id);
            $trade = TradeInRequest::whereKey($found->acquisition->valuation->request_id)->lockForUpdate()->firstOrFail();
            $payout = Payout::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($payout->status === 'PROCESSING' && $payout->prepared_by === $admin->user_id && (int)$payout->details_version === (int)$data['details_version'] && (int)$payout->amount === (int)$data['amount']) return;
            if ($payout->status !== 'PENDING') $this->fail('Khoản chi đã được người khác xử lý hoặc đã hoàn tất. Không chuyển tiền thêm.');
            $quote = $payout->acquisition->valuation;
            if ($trade->status !== 'ACCEPTED' || $quote->status !== 'ACCEPTED' || $trade->valuations()->orderByDesc('revision_number')->value('valuation_id') !== $quote->valuation_id || (int)$quote->final_price !== (int)$payout->amount) $this->fail('Khoản chi không khớp báo giá hiện tại đã được khách chấp nhận.');
            if (!$payout->beneficiary || (int)$payout->details_version !== (int)$data['details_version'] || (int)$payout->amount !== (int)$data['amount']) $this->fail('Người nhận hoặc số tiền đã thay đổi. Tải lại thông tin trước khi tạo QR.');
            $payout->update(['status'=>'PROCESSING','preparation_token'=>(string)Str::uuid(),'prepared_at'=>now(),'prepared_by'=>$admin->user_id]);
            $this->event($trade,$admin,'PAYMENT_PREPARED','Đã khóa người nhận phiên bản '.$payout->details_version.' và tạo QR chi trả. Chưa xác nhận đã chuyển tiền.',$payout);
        },3);
        return $this->admin($admin,$id);
    }
    public function cancelPreparation(User $admin, string $id, array $data): array
    {
        DB::transaction(function () use ($admin,$id,$data) {
            $found=Payout::with('acquisition.valuation')->findOrFail($id);
            $trade=TradeInRequest::whereKey($found->acquisition->valuation->request_id)->lockForUpdate()->firstOrFail();
            $payout=Payout::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($payout->status !== 'PROCESSING' || $payout->prepared_by !== $admin->user_id || !hash_equals((string)$payout->preparation_token,$data['preparation_token'])) $this->fail('Không thể mở lại khoản chi này. Tải lại trạng thái hoặc liên hệ người đang xử lý.');
            $payout->update(['status'=>'PENDING','preparation_token'=>null,'prepared_by'=>null,'prepared_at'=>null]);
            $this->event($trade,$admin,'PREPARATION_CANCELLED','Người xử lý xác nhận chưa chuyển tiền và mở lại khoản chi: '.$data['note'],$payout);
        },3);
        return $this->admin($admin,$id);
    }
}
