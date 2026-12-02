<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Inspection, InspectionChatMessage, InspectionMedia};
use App\Services\{InspectionChatService, SupportMedia};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InspectionChatController extends Controller
{
    public function __construct(private InspectionChatService $chat) {}
    public function index(Request $request, string $id)
    {
        $data = $request->validate(['after' => 'sometimes|integer|min:0', 'before' => 'sometimes|integer|min:1']);
        $trade = $this->chat->accessible($request->user(), $id);
        $query = InspectionChatMessage::with('sender')->where('request_id', $trade->request_id);
        if (isset($data['after'])) $messages = $query->where('id', '>', $data['after'])->orderBy('id')->limit(101)->get();
        else { if (isset($data['before'])) $query->where('id', '<', $data['before']); $messages = $query->latest('id')->limit(51)->get()->reverse()->values(); }
        $hasMore = $messages->count() > (isset($data['after']) ? 100 : 50);
        if ($hasMore) $messages = isset($data['after']) ? $messages->take(100) : $messages->slice(1);
        return $this->successResponse(['room' => $this->chat->metadata($trade, $request->user()), 'messages' => $messages->map(fn ($m) => $this->chat->present($m))->values(), 'has_more' => $hasMore]);
    }
    public function send(Request $request, string $id)
    {
        $trade = $this->chat->accessible($request->user(), $id);
        $data = $request->validate(['client_id' => 'required|uuid', 'body' => 'nullable|string|max:4000', 'attachments' => 'nullable|array|max:3', 'attachments.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:10240']);
        if (! trim($data['body'] ?? '') && ! $request->file('attachments')) throw ValidationException::withMessages(['body' => ['Nhập tin nhắn hoặc chọn tệp đính kèm.']]);
        return $this->successResponse($this->chat->present($this->chat->send($request->user(), $trade, $data, $request->file('attachments', []))), 'Đã gửi tin nhắn.', 201);
    }
    public function heartbeat(Request $request, string $id)
    {
        $trade = $this->chat->accessible($request->user(), $id);
        $data = $request->validate(['last_read_id' => 'nullable|integer|min:0']);
        $max = (int) InspectionChatMessage::where('request_id', $trade->request_id)->max('id');
        DB::table('inspection_chat_presence')->updateOrInsert(['request_id' => $trade->request_id, 'user_id' => $request->user()->user_id], ['last_seen_at' => now(), 'last_read_id' => min($max, $data['last_read_id'] ?? 0)]);
        return $this->successResponse($this->chat->metadata($trade, $request->user()));
    }
    public function file(Request $request, string $id, int $message, int $index)
    {
        $trade = $this->chat->accessible($request->user(), $id);
        return SupportMedia::response(InspectionChatMessage::where('request_id', $trade->request_id)->findOrFail($message)->attachments, $index);
    }
    public function evidence(Request $request, string $id)
    {
        $trade = $this->chat->accessible($request->user(), $id);
        $rows = InspectionMedia::whereIn('inspection_id', $trade->inspections()->pluck('inspection_id'))->latest()->get();
        return $this->successResponse($rows->map(fn ($row) => ['id' => $row->id, 'note' => $row->note, 'created_at' => $row->created_at, 'attachments' => SupportMedia::present($row->attachments, '/inspection-chat/'.$trade->request_id.'/evidence/'.$row->id.'/files')]));
    }
    public function addEvidence(Request $request, string $id)
    {
        $trade = $this->chat->accessible($request->user(), $id);
        $inspection = $trade->latestInspection;
        abort_unless($inspection && ($request->user()->hasRole('ADMIN') || $inspection->inspector_id === $request->user()->user_id), 403);
        $data = $request->validate(['note' => 'required|string|min:5|max:2000', 'attachments' => 'required|array|min:1|max:3', 'attachments.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:20480']);
        $files = SupportMedia::store($request->file('attachments'), 'inspection-proof');
        try { $row = InspectionMedia::create(['inspection_id' => $inspection->inspection_id, 'user_id' => $request->user()->user_id, 'note' => $data['note'], 'attachments' => $files]); }
        catch (\Throwable $error) { SupportMedia::discard($files); throw $error; }
        return $this->successResponse(['id' => $row->id], 'Đã lưu tư liệu kiểm định.', 201);
    }
    public function evidenceFile(Request $request, string $id, int $media, int $index)
    {
        $trade = $this->chat->accessible($request->user(), $id);
        $row = InspectionMedia::whereIn('inspection_id', $trade->inspections()->pluck('inspection_id'))->findOrFail($media);
        return SupportMedia::response($row->attachments, $index);
    }
}
