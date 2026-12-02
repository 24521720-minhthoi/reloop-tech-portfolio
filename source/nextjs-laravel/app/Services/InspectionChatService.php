<?php
namespace App\Services;

use App\Events\InspectionChatMessageSent;
use App\Models\{InspectionChatMessage, InspectionMedia, TradeInRequest, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InspectionChatService
{
    public function canAccess(User $user, TradeInRequest $request): bool
    {
        if ($user->status !== 'ACTIVE') return false;
        return $user->hasRole('ADMIN') || $request->user_id === $user->user_id
            || ($user->hasRole('INSPECTOR') && $request->latestInspection?->inspector_id === $user->user_id);
    }

    public function accessible(User $user, string $id): TradeInRequest
    {
        $request = TradeInRequest::with('latestInspection.inspector')->where(fn ($q) => $q->where('request_id', $id)->orWhere('tracking_code', $id))->firstOrFail();
        abort_unless($this->canAccess($user, $request), 403, 'Bạn không thuộc phiên trao đổi này.');
        return $request;
    }

    public function writable(TradeInRequest $request): bool
    {
        return $request->latestInspection !== null && ! in_array($request->status, ['PAID_OUT', 'COMPLETED', 'CANCELLED'], true)
            && in_array($request->logistics_status, ['IN_INSPECTION', 'FINAL_QUOTE_PENDING', 'RETURN_PENDING', 'RETURN_IN_TRANSIT'], true);
    }

    public function metadata(TradeInRequest $request, User $viewer): array
    {
        $inspector = $request->latestInspection?->inspector;
        $presence = $inspector ? DB::table('inspection_chat_presence')->where('request_id', $request->request_id)->where('user_id', $inspector->user_id)->first() : null;
        $closed = in_array($request->status, ['PAID_OUT', 'COMPLETED', 'CANCELLED'], true) || $request->logistics_status === 'RETURNED';
        $waiting = match ($request->logistics_status) {
            'PICKUP_SCHEDULED' => 'Hồ sơ đang chờ giao nhận máy. Sau khi kho nhận máy và phân công kỹ thuật viên, bạn có thể nhắn tại đây.',
            'IN_TRANSIT' => 'Máy đang được chuyển đến ReLoop. Chat sẽ mở sau khi kho xác nhận nhận máy và phân công kỹ thuật viên.',
            'WAREHOUSE_RECEIVED' => 'ReLoop đã nhận máy và đang chờ phân công kỹ thuật viên. Chat tự mở khi nhân viên bắt đầu kiểm định.',
            default => 'Chat sẽ mở khi ReLoop nhận máy và phân công kỹ thuật viên kiểm định.',
        };
        return [
            'request_id' => $request->request_id, 'tracking_code' => $request->tracking_code, 'logistics_status' => $request->logistics_status, 'writable' => $this->writable($request), 'closed' => $closed,
            'viewer_id' => $viewer->user_id, 'channel' => 'trade-in-order.'.$request->request_id,
            'inspector' => $inspector ? ['user_id' => $inspector->user_id, 'full_name' => $inspector->full_name, 'online' => $inspector->status === 'ACTIVE' && $presence && now()->diffInSeconds($presence->last_seen_at, true) < 65] : null,
            'state_message' => $closed ? 'Phiên trò chuyện đã kết thúc. Bạn vẫn có thể xem lại lịch sử.' : (! $inspector ? $waiting : (! $this->writable($request) ? 'Phiên trao đổi hiện chỉ cho phép xem lịch sử.' : 'Trao đổi trực tiếp với người phụ trách hồ sơ của bạn.')),
        ];
    }

    public function present(InspectionChatMessage $message): array
    {
        return ['id' => $message->id, 'client_id' => $message->client_id, 'body' => $message->body, 'sender_id' => $message->sender_id,
            'sender_name' => $message->sender?->full_name ?? 'Tài khoản ReLoop', 'sender_role' => $message->sender_role, 'created_at' => $message->created_at->toIso8601String(),
            'attachments' => SupportMedia::present($message->attachments, '/inspection-chat/'.$message->request_id.'/messages/'.$message->id.'/files')];
    }

    public function send(User $user, TradeInRequest $request, array $data, array $uploads): InspectionChatMessage
    {
        $existing = InspectionChatMessage::where('request_id', $request->request_id)->where('sender_id', $user->user_id)->where('client_id', $data['client_id'])->first();
        if ($existing) return $existing->load('sender');
        $files = SupportMedia::store($uploads, 'inspection-chat');
        try {
            $created = false;
            $message = DB::transaction(function () use ($user, $request, $data, $files, &$created) {
                $fresh = TradeInRequest::with('latestInspection')->whereKey($request->request_id)->lockForUpdate()->firstOrFail();
                abort_unless($this->canAccess($user, $fresh), 403);
                $existing = InspectionChatMessage::where('request_id', $fresh->request_id)->where('sender_id', $user->user_id)->where('client_id', $data['client_id'])->first();
                if ($existing) return $existing;
                if (! $this->writable($fresh)) throw ValidationException::withMessages(['chat' => ['Phiên trao đổi chưa mở hoặc đã kết thúc.']]);
                $created = true;
                return InspectionChatMessage::create(['request_id' => $fresh->request_id, 'sender_id' => $user->user_id, 'sender_role' => $user->hasRole('ADMIN') ? 'ADMIN' : ($user->hasRole('INSPECTOR') ? 'INSPECTOR' : 'BUYER'), 'client_id' => $data['client_id'], 'body' => $data['body'] ?? null, 'attachments' => $files]);
            }, 3);
        } catch (\Throwable $error) { SupportMedia::discard($files); throw $error; }
        if (! $created) SupportMedia::discard($files);
        if ($created) SupportRealtime::emit(new InspectionChatMessageSent($request->request_id, $message->id));
        return $message->load('sender');
    }
}
