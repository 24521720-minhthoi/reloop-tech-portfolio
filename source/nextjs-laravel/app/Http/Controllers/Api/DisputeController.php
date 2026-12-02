<?php
namespace App\Http\Controllers\Api;

use App\Events\DisputeUpdated;
use App\Http\Controllers\Controller;
use App\Models\{Dispute, DisputeMessage, InspectionMedia, Order, OrderItem, TradeInRequest, User};
use App\Services\{DisputeService, SupportMedia, SupportRealtime};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};

class DisputeController extends Controller
{
    public function __construct(private DisputeService $service) {}
    private function summary(Dispute $case): array
    {
        return $case->only(['dispute_id', 'case_code', 'kind', 'title', 'reason', 'priority', 'status', 'order_id', 'listing_id', 'request_id', 'created_at', 'updated_at']) + ['customer_name' => $case->customer?->full_name, 'product_name' => $case->listing?->title ?? $case->tradeIn?->productModel?->model_name];
    }
    private function listing(Request $request, string $scope)
    {
        $request->validate(['page' => 'sometimes|integer|min:1', 'q' => 'nullable|string|max:255', 'status' => 'nullable|in:OPEN,IN_REVIEW,RESOLVED,REJECTED', 'priority' => 'nullable|in:HIGH,MEDIUM,LOW', 'kind' => 'nullable|in:B2C,C2B']);
        $query = Dispute::with(['customer', 'listing', 'tradeIn.productModel']);
        if ($scope === 'buyer') $query->where('user_id', $request->user()->user_id);
        if ($scope === 'inspector' && ! $request->user()->hasRole('ADMIN')) $query->where(fn ($q) => $q->whereHas('inspection', fn ($i) => $i->where('inspector_id', $request->user()->user_id))->orWhereHas('participants', fn ($p) => $p->where('users.user_id', $request->user()->user_id)));
        foreach (['status', 'priority', 'kind'] as $field) if ($request->filled($field)) $query->where($field, $request->input($field));
        if ($search = $request->input('q')) $query->where(fn ($q) => $q->where('case_code', 'like', "%$search%")->orWhere('title', 'like', "%$search%"));
        $page = $query->latest()->paginate(20); $page->getCollection()->transform(fn ($case) => $this->summary($case));
        return $this->successResponse($page);
    }
    public function mine(Request $request) { return $this->listing($request, 'buyer'); }
    public function adminIndex(Request $request) { return $this->listing($request, 'admin'); }
    public function inspectorIndex(Request $request) { return $this->listing($request, 'inspector'); }
    public function choices(Request $request)
    {
        return $this->successResponse([
            'orders' => Order::with('items')->where('buyer_id', $request->user()->user_id)->whereIn('status', ['PAID', 'SHIPPED', 'DELIVERED', 'COMPLETED'])->latest()->get()->map(fn ($o) => $o->only(['order_id', 'created_at', 'items'])),
            'trade_ins' => TradeInRequest::with('productModel')->where('user_id', $request->user()->user_id)->latest()->get()->map(fn ($r) => ['request_id' => $r->request_id, 'tracking_code' => $r->tracking_code, 'model_name' => $r->productModel?->model_name, 'status' => $r->logistics_status]),
        ]);
    }
    public function store(Request $request)
    {
        $data = $request->validate(['kind' => 'required|in:B2C,C2B', 'order_id' => 'required_if:kind,B2C|nullable|uuid', 'listing_id' => 'required_if:kind,B2C|nullable|uuid', 'request_id' => 'required_if:kind,C2B|nullable|uuid',
            'reason' => 'required|in:NOT_AS_DESCRIBED,TRANSPORT_DAMAGE,PART_SWAP,PAYOUT_DELAY,OTHER', 'title' => 'required|string|min:5|max:160', 'description' => 'required|string|min:20|max:6000',
            'evidence' => [Rule::requiredIf(in_array($request->input('reason'), ['NOT_AS_DESCRIBED', 'TRANSPORT_DAMAGE', 'PART_SWAP'], true)), 'array', 'max:5'], 'evidence.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:20480']);
        if ($data['kind'] === 'B2C' && $data['reason'] === 'PAYOUT_DELAY') throw ValidationException::withMessages(['reason' => ['Chậm chi trả thu mua chỉ áp dụng cho hồ sơ C2B.']]);
        $case = $this->service->create($request->user(), $data, $request->file('evidence', []));
        return $this->successResponse($this->summary($case), 'Đã tiếp nhận hồ sơ hỗ trợ.', 201);
    }
    public function show(Request $request, string $id)
    {
        $case = $this->service->accessible($request->user(), $id); $admin = $request->user()->hasRole('ADMIN');
        $messages = $case->messages()->with('sender')->latest('id')->limit(100)->get()->reverse()->values();
        $data = $this->summary($case) + $case->only(['description', 'resolution_type', 'resolution_note', 'order_return_id', 'resolved_at']);
        $data += ['evidence' => SupportMedia::present($case->evidence, '/disputes/'.$id.'/evidence'), 'messages' => $messages->map(fn ($m) => $this->service->presentMessage($m)),
            'viewer_id' => $request->user()->user_id, 'writable' => $this->service->active($case), 'channel' => 'dispute.'.$id,
            'participants' => $case->participants->map(fn ($p) => $p->only(['user_id', 'full_name'])), 'inspector' => $case->inspection?->inspector?->only(['user_id', 'full_name']), 'voucher' => $case->voucher?->only(['code', 'amount', 'status', 'expires_at'])];
        $purchaseItem = $case->kind === 'B2C' ? OrderItem::where('order_id', $case->order_id)->where('listing_id', $case->listing_id)->first() : null;
        $data['device_value'] = (float) ($purchaseItem ? ($purchaseItem->unit_price ?? $purchaseItem->price_at_purchase) : ($case->tradeIn?->latestInspection?->latestValuation?->final_price ?? $case->tradeIn?->preliminary_price ?? 0));
        $data['inspection_evidence'] = $admin && $case->inspection_id ? InspectionMedia::where('inspection_id', $case->inspection_id)->latest()->get()->map(fn ($m) => ['id' => $m->id, 'note' => $m->note, 'created_at' => $m->created_at, 'attachments' => SupportMedia::present($m->attachments, '/disputes/'.$id.'/inspection-evidence/'.$m->id.'/files')]) : [];
        return $this->successResponse($data);
    }
    public function messages(Request $request, string $id)
    {
        $case = $this->service->accessible($request->user(), $id); $request->validate(['after' => 'sometimes|integer|min:0', 'before' => 'sometimes|integer|min:1']);
        $query = $case->messages()->with('sender');
        if ($request->filled('before')) $rows = $query->where('id', '<', $request->integer('before'))->latest('id')->limit(100)->get()->reverse()->values();
        else $rows = $query->where('id', '>', $request->integer('after'))->orderBy('id')->limit(100)->get();
        return $this->successResponse(['messages' => $rows->map(fn ($m) => $this->service->presentMessage($m)), 'writable' => $this->service->active($case), 'status' => $case->status]);
    }
    public function send(Request $request, string $id)
    {
        $case = $this->service->accessible($request->user(), $id);
        $data = $request->validate(['client_id' => 'required|uuid', 'body' => 'nullable|string|max:4000', 'attachments' => 'nullable|array|max:3', 'attachments.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:20480']);
        if (! trim($data['body'] ?? '') && ! $request->file('attachments')) throw ValidationException::withMessages(['body' => ['Nhập nội dung hoặc chọn tệp đính kèm.']]);
        return $this->successResponse($this->service->presentMessage($this->service->send($request->user(), $case, $data, $request->file('attachments', []))), 'Đã gửi.', 201);
    }
    public function review(Request $request, string $id)
    {
        $data = $request->validate(['priority' => 'required|in:HIGH,MEDIUM,LOW']);
        $case = DB::transaction(function () use ($id, $request, $data) {
            $case = Dispute::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! $this->service->active($case)) throw ValidationException::withMessages(['status' => ['Hồ sơ đã kết thúc.']]);
            $case->update(['status' => 'IN_REVIEW', 'priority' => $data['priority'], 'assigned_admin_id' => $request->user()->user_id]);
            return $case;
        });
        SupportRealtime::emit(new DisputeUpdated($id)); return $this->successResponse($this->summary($case));
    }
    public function participant(Request $request, string $id)
    {
        $data = $request->validate(['user_id' => 'required|uuid']); $case = Dispute::findOrFail($id);
        $staff = User::where('status', 'ACTIVE')->whereHas('roles', fn ($q) => $q->whereIn('role_code', ['ADMIN', 'INSPECTOR']))->findOrFail($data['user_id']);
        DB::table('dispute_participants')->insertOrIgnore(['dispute_id' => $case->dispute_id, 'user_id' => $staff->user_id]);
        SupportRealtime::emit(new DisputeUpdated($id)); return $this->successResponse(null, 'Đã mời nhân viên vào hồ sơ.');
    }
    public function resolve(Request $request, string $id)
    {
        $data = $request->validate(['resolution' => 'required|in:RETURN_REFUND,REFUND_ONLY,WALLET_CREDIT,VOUCHER,EXPLANATION,REJECT', 'note' => 'required|string|min:10|max:4000',
            'amount' => 'required_if:resolution,WALLET_CREDIT,VOUCHER|nullable|integer|min:1|max:999999999', 'evidence' => 'nullable|array|max:5', 'evidence.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:20480',
            'inspection_media_ids' => 'nullable|array|max:5', 'inspection_media_ids.*' => 'integer|distinct']);
        $case = $this->service->accessible($request->user(), $id);
        return $this->successResponse($this->summary($this->service->resolve($request->user(), $case, $data, $request->file('evidence', []))), 'Đã lưu phương án xử lý.');
    }
    public function file(Request $request, string $id, int $index) { return SupportMedia::response($this->service->accessible($request->user(), $id)->evidence, $index); }
    public function messageFile(Request $request, string $id, int $message, int $index)
    {
        $case = $this->service->accessible($request->user(), $id);
        return SupportMedia::response($case->messages()->findOrFail($message)->attachments, $index);
    }
    public function inspectionFile(Request $request, string $id, int $media, int $index)
    {
        $case = $this->service->accessible($request->user(), $id); abort_unless($request->user()->hasRole('ADMIN'), 403);
        return SupportMedia::response(InspectionMedia::where('inspection_id', $case->inspection_id)->findOrFail($media)->attachments, $index);
    }
}
