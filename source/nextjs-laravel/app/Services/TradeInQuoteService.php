<?php
namespace App\Services;

use App\Events\{InspectionChatMessageSent, TradeInQuoteUpdated};
use App\Models\{InspectionChatMessage, TradeInRequest, User, Valuation};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TradeInQuoteService
{
    public function history(TradeInRequest $trade): \Illuminate\Database\Eloquent\Collection
    {
        return $trade->valuations()->orderByDesc('revision_number')->get();
    }

    public function present(Valuation $quote): array
    {
        $data = $quote->only(['valuation_id', 'revision_number', 'previous_valuation_id', 'final_price', 'status', 'expired_at', 'created_at', 'issuer_name', 'revision_reason']);
        if ($quote->status === 'PENDING' && $quote->expired_at->isPast()) $data['status'] = 'EXPIRED';
        return $data;
    }

    public function canRevise(TradeInRequest $trade, ?Valuation $quote): bool
    {
        return $quote && in_array($trade->status, ['VALUATED', 'VALUED', 'EXPIRED'], true)
            && $trade->logistics_status === LogisticsService::STATUS_FINAL_QUOTE_PENDING
            && in_array($quote->status, ['PENDING', 'EXPIRED'], true)
            && ! $trade->valuations()->whereHas('acquisition')->exists() && ! $trade->reverseShipments()->exists();
    }

    public function room(TradeInRequest $trade, User $viewer): array
    {
        $history = $this->history($trade); $current = $history->first();
        return ['request_id' => $trade->request_id, 'current' => $current ? $this->present($current) : null,
            'history' => $history->map(fn ($q) => $this->present($q))->values(),
            'can_revise' => $viewer->hasRole('ADMIN') && $this->canRevise($trade, $current),
            'is_admin' => $viewer->hasRole('ADMIN'),
            'revision_hint' => $this->canRevise($trade, $current) ? 'Điều chỉnh chỉ có hiệu lực sau khi khách xác nhận báo giá mới.' : 'Chỉ điều chỉnh báo giá đang chờ phản hồi hoặc đã hết hạn, trước khi khách chốt bán hay yêu cầu nhận lại máy.'];
    }

    public function revise(User $admin, string $id, array $data): Valuation
    {
        abort_unless($admin->status === 'ACTIVE' && $admin->hasRole('ADMIN'), 403);
        return DB::transaction(function () use ($admin, $id, $data) {
            // All quote issuance and customer decisions serialize on the same request.
            $trade = TradeInRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            $current = $trade->valuations()->orderByDesc('revision_number')->lockForUpdate()->first();
            if (! $this->canRevise($trade, $current)) throw ValidationException::withMessages(['valuation' => ['Hồ sơ không còn cho phép điều chỉnh giá. Không thể sửa báo giá đã chốt bán hoặc đang trả máy.']]);
            if ($current->valuation_id !== $data['expected_valuation_id']) throw ValidationException::withMessages(['valuation' => ['Báo giá đã thay đổi. Vui lòng tải lại và xem phiên bản mới nhất trước khi điều chỉnh.']]);
            $expired = $current->status === 'EXPIRED' || $current->expired_at->isPast();
            if (! $expired && (int) $current->final_price === (int) $data['final_price']) throw ValidationException::withMessages(['final_price' => ['Giá mới phải khác giá hiện tại. Nếu giữ nguyên giá, hãy giải thích cho khách qua chat. Báo giá đã hết hạn có thể được phát hành lại với cùng mức giá.']]);
            $current->update(['status' => 'SUPERSEDED']);
            $quote = Valuation::create(['inspection_id' => $current->inspection_id, 'revision_number' => $current->revision_number + 1,
                'previous_valuation_id' => $current->valuation_id, 'issued_by' => $admin->user_id, 'issuer_name' => $admin->full_name,
                'final_price' => $data['final_price'], 'revision_reason' => $data['reason'], 'expired_at' => now()->addHours($data['valid_hours'] ?? 48), 'status' => 'PENDING']);
            $trade->update(['status' => 'VALUATED']);
            $amount = fn ($value) => number_format((float) $value, 0, ',', '.').'đ';
            $description = 'Báo giá phiên bản '.$quote->revision_number.': '.$amount($current->final_price).' → '.$amount($quote->final_price).'. Lý do: '.$data['reason'].'. Khách cần xem và xác nhận báo giá mới.';
            app(LogisticsService::class)->recordTrackingEvent($trade, LogisticsService::STATUS_FINAL_QUOTE_PENDING, 'Đã điều chỉnh báo giá thu mua', $description);
            $message = InspectionChatMessage::create(['request_id' => $trade->request_id, 'sender_id' => $admin->user_id, 'sender_role' => 'ADMIN', 'client_id' => (string) Str::uuid(), 'body' => $description, 'attachments' => []]);
            DB::afterCommit(function () use ($trade, $message) {
                SupportRealtime::emit(new TradeInQuoteUpdated($trade->request_id));
                SupportRealtime::emit(new InspectionChatMessageSent($trade->request_id, $message->id));
            });
            return $quote;
        }, 3);
    }
}
