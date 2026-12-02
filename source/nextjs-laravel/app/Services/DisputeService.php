<?php
namespace App\Services;

use App\Events\DisputeUpdated;
use App\Models\{CompensationVoucher, Dispute, DisputeMessage, Inspection, InspectionMedia, Order, OrderItem, OrderReturn, PassportVersion, TradeInRequest, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DisputeService
{
    public function canAccess(User $user, Dispute $case): bool
    {
        return $user->status === 'ACTIVE' && ($user->hasRole('ADMIN') || $case->user_id === $user->user_id || ($user->hasRole('INSPECTOR') && ($case->inspection?->inspector_id === $user->user_id || $case->participants()->where('users.user_id', $user->user_id)->exists())));
    }
    public function accessible(User $user, string $id): Dispute
    {
        $case = Dispute::with(['customer', 'inspection.inspector', 'tradeIn.productModel', 'order', 'listing', 'participants', 'voucher'])->findOrFail($id);
        abort_unless($this->canAccess($user, $case), 403, 'Bạn không thuộc hồ sơ hỗ trợ này.');
        return $case;
    }
    public function active(Dispute $case): bool { return in_array($case->status, ['OPEN', 'IN_REVIEW'], true); }
    public function presentMessage(DisputeMessage $message): array
    {
        return ['id' => $message->id, 'client_id' => $message->client_id, 'sender_id' => $message->sender_id, 'sender_name' => $message->sender?->full_name ?? 'ReLoop', 'sender_role' => $message->sender_role, 'body' => $message->body, 'created_at' => $message->created_at->toIso8601String(), 'attachments' => SupportMedia::present($message->attachments, '/disputes/'.$message->dispute_id.'/messages/'.$message->id.'/files')];
    }
    public function create(User $user, array $data, array $uploads): Dispute
    {
        $files = SupportMedia::store($uploads, 'dispute-evidence');
        try {
            $case = DB::transaction(function () use ($user, $data, $files) {
                $inspection = null; $item = null; $order = null; $trade = null;
                if ($data['kind'] === 'B2C') {
                    $order = Order::where('buyer_id', $user->user_id)->whereKey($data['order_id'])->lockForUpdate()->firstOrFail();
                    if (! in_array($order->status, ['PAID', 'SHIPPED', 'DELIVERED', 'COMPLETED'], true)) throw ValidationException::withMessages(['order' => ['Chọn đơn đã thanh toán để gửi khiếu nại sau mua.']]);
                    $item = OrderItem::where('order_id', $order->order_id)->where('listing_id', $data['listing_id'])->firstOrFail();
                    $origin = PassportVersion::find($item->passport_version_id)?->snapshot_data['trade_in_request_id'] ?? null;
                    if ($origin) $inspection = Inspection::where('request_id', $origin)->latest()->first();
                    $key = 'B2C:'.$order->order_id.':'.$item->listing_id;
                } else {
                    $trade = TradeInRequest::where('user_id', $user->user_id)->whereKey($data['request_id'])->lockForUpdate()->firstOrFail();
                    $inspection = $trade->latestInspection;
                    $key = 'C2B:'.$trade->request_id;
                }
                if (Dispute::where('active_key', $key)->exists()) throw ValidationException::withMessages(['dispute' => ['Thiết bị này đang có hồ sơ hỗ trợ mở. Vui lòng bổ sung vào hồ sơ hiện tại.']]);
                $case = Dispute::create(['case_code' => 'RLT-CASE-'.strtoupper(Str::random(10)), 'user_id' => $user->user_id, 'kind' => $data['kind'], 'order_id' => $order?->order_id, 'listing_id' => $item?->listing_id,
                    'request_id' => $trade?->request_id, 'inspection_id' => $inspection?->inspection_id, 'active_key' => $key, 'reason' => $data['reason'], 'title' => $data['title'], 'description' => $data['description'], 'evidence' => $files,
                    'priority' => in_array($data['reason'], ['TRANSPORT_DAMAGE', 'PART_SWAP'], true) ? 'HIGH' : 'MEDIUM', 'status' => 'OPEN']);
                DisputeMessage::create(['dispute_id' => $case->dispute_id, 'sender_id' => $user->user_id, 'sender_role' => 'BUYER', 'client_id' => (string) Str::uuid(), 'body' => $data['description'], 'attachments' => []]);
                return $case;
            }, 3);
        } catch (\Throwable $error) { SupportMedia::discard($files); throw $error; }
        return $case;
    }
    public function send(User $user, Dispute $case, array $data, array $uploads): DisputeMessage
    {
        $existing = DisputeMessage::where('dispute_id', $case->dispute_id)->where('sender_id', $user->user_id)->where('client_id', $data['client_id'])->first();
        if ($existing) return $existing->load('sender');
        $files = SupportMedia::store($uploads, 'dispute-messages');
        try {
            $created = false;
            $message = DB::transaction(function () use ($user, $case, $data, $files, &$created) {
                $fresh = Dispute::whereKey($case->dispute_id)->lockForUpdate()->firstOrFail();
                abort_unless($this->canAccess($user, $fresh), 403);
                $existing = DisputeMessage::where('dispute_id', $fresh->dispute_id)->where('sender_id', $user->user_id)->where('client_id', $data['client_id'])->first();
                if ($existing) return $existing;
                if (! $this->active($fresh)) throw ValidationException::withMessages(['message' => ['Hồ sơ đã kết thúc và chỉ cho phép xem lịch sử.']]);
                $created = true;
                return DisputeMessage::create(['dispute_id' => $case->dispute_id, 'sender_id' => $user->user_id, 'sender_role' => $user->hasRole('ADMIN') ? 'ADMIN' : ($user->hasRole('INSPECTOR') ? 'INSPECTOR' : 'BUYER'), 'client_id' => $data['client_id'], 'body' => $data['body'] ?? null, 'attachments' => $files]);
            }, 3);
        } catch (\Throwable $error) { SupportMedia::discard($files); throw $error; }
        if (! $created) SupportMedia::discard($files);
        SupportRealtime::emit(new DisputeUpdated($case->dispute_id));
        return $message->load('sender');
    }
    public function resolve(User $admin, Dispute $case, array $data, array $uploads): Dispute
    {
        $uploaded = SupportMedia::store($uploads, 'dispute-resolution');
        try {
            $result = DB::transaction(function () use ($admin, $case, $data, $uploaded) {
                $case = Dispute::with(['inspection', 'tradeIn.latestInspection.latestValuation'])->whereKey($case->dispute_id)->lockForUpdate()->firstOrFail();
                if (! $this->active($case) || $case->order_return_id) throw ValidationException::withMessages(['status' => ['Hồ sơ đã có kết quả hoặc đã chuyển sang quy trình hoàn hàng. Không thể tạo thêm phương án bồi thường.']]);
                $files = $uploaded;
                foreach ($data['inspection_media_ids'] ?? [] as $mediaId) {
                    $media = InspectionMedia::where('inspection_id', $case->inspection_id)->findOrFail($mediaId);
                    $files = array_merge($files, $media->attachments);
                }
                $type = $data['resolution'];
                if ($type === 'REJECT' && ! $files && ! $case->messages()->whereIn('sender_role', ['ADMIN', 'INSPECTOR'])->whereJsonLength('attachments', '>', 0)->exists()) {
                    throw ValidationException::withMessages(['evidence' => ['Đính kèm bằng chứng đối soát hoặc chọn tư liệu kiểm định trước khi bác bỏ khiếu nại.']]);
                }
                $status = 'RESOLVED'; $returnId = null;
                if (in_array($type, ['RETURN_REFUND', 'REFUND_ONLY'], true)) {
                    if ($case->kind !== 'B2C') throw ValidationException::withMessages(['resolution' => ['Hồ sơ C2B không phải đơn mua B2C. Chọn giải thích hoặc bồi thường phù hợp.']]);
                    $service = app(OrderReturnService::class);
                    $return = OrderReturn::where('order_id', $case->order_id)->where('listing_id', $case->listing_id)->whereNotIn('status', ['REJECTED', 'CANCELLED'])->first();
                    if ($return?->status === 'REFUNDED') throw ValidationException::withMessages(['resolution' => ['Thiết bị đã được hoàn tiền. Không được tạo khoản hoàn lần hai.']]);
                    if (! $return) $return = $service->create($case->user_id, ['order_id' => $case->order_id, 'listing_id' => $case->listing_id, 'reason' => $case->reason === 'TRANSPORT_DAMAGE' ? 'DAMAGED' : 'OTHER', 'description' => $case->description, 'requested_resolution' => $type], $case->evidence);
                    if ($return->status === 'REQUESTED') $return = $service->review($return->return_id, $type === 'RETURN_REFUND' ? 'APPROVE_RETURN' : 'REFUND_ONLY', $data['note']);
                    if ($return->approved_resolution !== $type) throw ValidationException::withMessages(['resolution' => ['Hồ sơ hoàn hàng hiện có đang theo phương án khác. Vui lòng xử lý hồ sơ đó.']]);
                    if ($type === 'RETURN_REFUND' && ! $return->tracking_code) $return->update(['tracking_code' => 'RLT-RTN-'.strtoupper(Str::random(10))]);
                    $returnId = $return->return_id; $status = 'IN_REVIEW';
                } elseif (in_array($type, ['WALLET_CREDIT', 'VOUCHER'], true)) {
                    $purchase = $case->kind === 'B2C' ? OrderItem::where('order_id', $case->order_id)->where('listing_id', $case->listing_id)->firstOrFail() : null;
                    $cap = $case->kind === 'B2C'
                        ? (float) ($purchase->unit_price ?? $purchase->price_at_purchase ?? 0)
                        : (float) ($case->tradeIn?->latestInspection?->latestValuation?->final_price ?? $case->tradeIn?->preliminary_price ?? 0);
                    $amount = (int) ($data['amount'] ?? 0);
                    if ($amount < 1 || $amount > $cap) throw ValidationException::withMessages(['amount' => ['Khoản bồi thường phải lớn hơn 0 và không vượt giá trị thiết bị trong hồ sơ.']]);
                    if ($type === 'WALLET_CREDIT') app(CompensationService::class)->credit($case, $amount, 'DISPUTE_COMPENSATION', $data['note']);
                    else CompensationVoucher::create(['dispute_id' => $case->dispute_id, 'user_id' => $case->user_id, 'code' => 'RL-'.strtoupper(Str::random(12)), 'amount' => $amount, 'status' => 'ISSUED', 'expires_at' => now()->addDays(90)]);
                } elseif ($type === 'REJECT') $status = 'REJECTED';
                $case->update(['status' => $status, 'resolution_type' => $type, 'resolution_note' => $data['note'], 'order_return_id' => $returnId, 'assigned_admin_id' => $admin->user_id,
                    'resolved_at' => $status === 'IN_REVIEW' ? null : now(), 'active_key' => $status === 'IN_REVIEW' ? $case->active_key : null]);
                DisputeMessage::create(['dispute_id' => $case->dispute_id, 'sender_id' => $admin->user_id, 'sender_role' => 'ADMIN', 'client_id' => (string) Str::uuid(), 'body' => $data['note'], 'attachments' => $files]);
                return $case;
            }, 3);
        } catch (\Throwable $error) { SupportMedia::discard($uploaded); throw $error; }
        SupportRealtime::emit(new DisputeUpdated($case->dispute_id));
        return $result;
    }
}
