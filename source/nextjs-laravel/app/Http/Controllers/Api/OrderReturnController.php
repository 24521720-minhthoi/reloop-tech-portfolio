<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderReturn;
use App\Services\OrderReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OrderReturnController extends Controller
{
    public function __construct(private OrderReturnService $service) {}

    public function index(Request $request)
    {
        $cases = OrderReturn::with(['listing', 'events'])->where('user_id', $request->user()->user_id)->latest()->get();

        return $this->successResponse($cases->map(fn ($case) => $this->present($case)));
    }

    public function adminIndex()
    {
        return $this->successResponse(OrderReturn::with(['listing', 'events'])->latest()->get()->map(fn ($case) => $this->present($case)));
    }

    public function show(Request $request, string $id)
    {
        return $this->successResponse($this->present($this->accessible($request, $id)));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'order_id' => 'required|uuid', 'listing_id' => 'required|uuid',
            'reason' => 'required|in:DAMAGED,NOT_AS_DESCRIBED,WRONG_ITEM,MISSING_ITEM,NOT_RECEIVED,OTHER',
            'description' => 'required|string|min:10|max:2000',
            'requested_resolution' => 'required|in:RETURN_REFUND,REFUND_ONLY',
            'evidence_files' => [Rule::requiredIf($request->input('reason') !== 'NOT_RECEIVED'), 'array', 'max:5'],
            'evidence_files.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:10240',
        ]);
        $files = [];
        try {
            foreach ($request->file('evidence_files', []) as $file) {
                $files[] = ['path' => $file->store('return-evidence', 'local'), 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType()];
            }
            $case = $this->service->create($request->user()->user_id, $data, $files);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete(array_column($files, 'path'));
            throw $error;
        }

        return $this->successResponse($this->present($case), 'Đã gửi yêu cầu trả hàng/hoàn tiền.', 201);
    }

    public function shipment(Request $request, string $id)
    {
        $data = $request->validate([
            'pickup_method' => 'required|in:DOOR_TO_DOOR_PICKUP,DROP_OFF',
            'pickup_address' => 'required_if:pickup_method,DOOR_TO_DOOR_PICKUP|nullable|string|max:500',
            'contact_name' => 'required|string|max:100', 'contact_phone' => 'required|string|max:30',
            'external_carrier' => 'required_if:pickup_method,DROP_OFF|nullable|string|min:2|max:100',
            'external_tracking' => 'required_if:pickup_method,DROP_OFF|nullable|string|min:3|max:120',
        ]);

        return $this->successResponse($this->present($this->service->shipment($id, $request->user()->user_id, $data)));
    }

    public function cancel(Request $request, string $id)
    {
        return $this->successResponse($this->present($this->service->cancel($id, $request->user()->user_id)));
    }

    public function review(Request $request, string $id)
    {
        $data = $request->validate(['decision' => 'required|in:APPROVE_RETURN,REFUND_ONLY,REJECT', 'note' => 'required|string|min:5|max:2000', 'confirmed_no_delivery'=>'sometimes|accepted', 'carrier_reference'=>'nullable|string|min:3|max:120']);

        return $this->successResponse($this->present($this->service->review($id, $data['decision'], $data['note'], $data)));
    }

    public function status(Request $request, string $id)
    {
        $data = $request->validate(['status' => 'required|in:IN_TRANSIT,RECEIVED,REFUND_PENDING,REFUNDED', 'note' => 'required|string|min:5|max:2000', 'refund_reference' => 'nullable|string|max:120']);

        return $this->successResponse($this->present($this->service->updateStatus($id, $data['status'], $data['note'], $data['refund_reference'] ?? null)));
    }

    public function evidence(Request $request, string $id, int $index)
    {
        $case = $this->accessible($request, $id);
        $file = $case->evidence_files[$index] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name'], ['Cache-Control' => 'private, no-store']);
    }

    public function requestEvidence(Request $r, string $id)
    {
        $data=$r->validate(['note'=>'required|string|min:10|max:1500']);
        return $this->successResponse($this->present($this->service->requestEvidence($id,$data['note'])));
    }
    public function extend(Request $r, string $id)
    {
        $data=$r->validate(['note'=>'required|string|min:10|max:1500']);
        return $this->successResponse($this->present($this->service->extend($id,$data['note'])));
    }
    public function inspection(Request $r, string $id)
    {
        $data=$r->validate(['serial_reference'=>'required|string|min:3|max:100','accessories'=>'required|string|min:5|max:700','condition'=>'required|string|min:5|max:1500','result'=>'required|in:PASS,REVIEW','note'=>'required|string|min:10|max:1500','confirmed'=>'required|accepted']);
        return $this->successResponse($this->present($this->service->inspect($id,$data)));
    }
    public function addEvidence(Request $r, string $id)
    {
        $this->accessible($r,$id);
        $data=$r->validate(['note'=>'required|string|min:5|max:1000','evidence_files'=>'required|array|min:1|max:5','evidence_files.*'=>'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:10240']);
        $files=[];
        try {
            foreach ($r->file('evidence_files',[]) as $file) $files[]=['path'=>$file->store('return-evidence','local'),'name'=>$file->getClientOriginalName(),'mime'=>$file->getMimeType()];
            $case=$this->service->addEvidence($id,$r->user()->user_id,$files,$data['note']);
        } catch (\Throwable $e) { Storage::disk('local')->delete(array_column($files,'path')); throw $e; }
        return $this->successResponse($this->present($case));
    }

    private function accessible(Request $request, string $id): OrderReturn
    {
        $query = OrderReturn::with(['listing', 'events']);
        if (! $request->user()->roles()->where('role_code', 'ADMIN')->exists()) {
            $query->where('user_id', $request->user()->user_id);
        }

        return $query->findOrFail($id);
    }

    private function present(OrderReturn $case): array
    {
        return array_merge($case->only(['return_id', 'order_id', 'listing_id', 'reason', 'description', 'requested_resolution', 'approved_resolution', 'status', 'refund_amount', 'wallet_refund_amount', 'review_note', 'pickup_method', 'pickup_address', 'contact_name', 'contact_phone', 'tracking_code', 'refund_reference', 'created_at']), [
            'product_name' => $case->listing?->title,
            'review_due_at'=>$case->review_due_at, 'ship_by'=>$case->ship_by, 'received_at'=>$case->received_at,
            'inspection_identifiers'=>auth()->user()?->hasRole('ADMIN') ? ($case->listing?->deviceUnit?->identifiers?->flatMap(fn($i)=>array_filter([$i->serial_number,$i->imei]))->values()->all()??[]) : [],
            'inspection'=>$case->inspection, 'evidence_request'=>$case->evidence_request, 'external_carrier'=>$case->external_carrier, 'external_tracking'=>$case->external_tracking,
            'shipping_refund_amount'=>(int)$case->shipping_refund_amount,
            'can_cancel'=>in_array($case->status,['REQUESTED','APPROVED','AWAITING_SHIPMENT']) && !$case->external_tracking && !$case->carrierShipments()->whereNotIn('status',['CANCELLED'])->exists(),
            'carrier_logistics_required'=>config('shipping.mode')==='ghn_staging' && $case->pickup_method==='DOOR_TO_DOOR_PICKUP',
            'policy'=>$this->service->policy($case->order),
            'notifications'=>\Illuminate\Support\Facades\DB::table('after_sales_notifications')->where('order_id',$case->order_id)->where('event_key','like','return:%')->latest('id')->limit(5)->get(['title','status','created_at']),
            'evidence' => collect($case->evidence_files)->map(fn ($file, $index) => ['index' => $index, 'name' => $file['name'], 'mime' => $file['mime']])->values(),
            'timeline' => $case->events->map(fn ($event) => $event->only(['event_id', 'status', 'note', 'created_at'])),
        ]);
    }
}
