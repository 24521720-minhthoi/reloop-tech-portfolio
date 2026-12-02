<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GradingPolicy;
use App\Models\TradeInRequest;
use App\Models\User;
use App\Services\InspectorService;
use App\Services\LogisticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TradeInOperationsController extends Controller
{
    public function index(Request $request)
    {
        $query = TradeInRequest::with(['productModel', 'reverseShipment', 'trackings', 'inspections.valuations', 'inspections.inspector','carrierShipments']);
        if (! $request->user()->hasRole('ADMIN')) $query->where(fn ($q) => $q->whereIn('logistics_status', ['PICKUP_SCHEDULED', 'IN_TRANSIT', 'WAREHOUSE_ARRIVED', 'WAREHOUSE_RECEIVED'])->orWhereHas('inspections', fn ($i) => $i->where('inspector_id', $request->user()->user_id)));
        return $this->successResponse($query->latest()->get()->map(function($trade){$trade->setAttribute('carrier_logistics_required',config('shipping.mode')==='ghn_staging'&&$trade->delivery_method===LogisticsService::DELIVERY_DOOR_TO_DOOR);return $trade;}));
    }

    public function inspectors()
    {
        return $this->successResponse(User::where('status', 'ACTIVE')->whereHas('roles', fn ($q) => $q->whereIn('role_code', ['INSPECTOR', 'ADMIN']))->orderBy('full_name')->get(['user_id', 'full_name']));
    }

    public function start(Request $request, string $id, InspectorService $inspector)
    {
        $data = $request->validate(['inspector_id' => 'required|uuid|exists:users,user_id']);
        $assigned = User::findOrFail($data['inspector_id']);
        abort_unless($assigned->status === 'ACTIVE' && $assigned->hasRole(['ADMIN', 'INSPECTOR']), 422);
        abort_unless($request->user()->hasRole('ADMIN') || $assigned->user_id === $request->user()->user_id, 403);
        $result = DB::transaction(function () use ($id, $assigned, $inspector) {
            $trade = TradeInRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($trade->logistics_status !== LogisticsService::STATUS_WAREHOUSE_RECEIVED) throw ValidationException::withMessages(['status' => ['Chỉ bắt đầu kiểm định sau khi kho xác nhận nhận máy.']]);
            return $inspector->startInspection($id, $assigned->user_id);
        });
        return $this->successResponse($result, 'Đã phân công và bắt đầu kiểm định. Phiên chat đã mở.', 201);
    }

    public function status(Request $request, string $id, LogisticsService $logistics)
    {
        $data = $request->validate(['status' => 'required|in:IN_TRANSIT,WAREHOUSE_RECEIVED,RETURN_IN_TRANSIT,RETURNED', 'note' => 'required|string|min:5|max:1000']);
        $result = DB::transaction(function () use ($id, $data, $logistics) {
            $tradeIn = TradeInRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            $expected = ['IN_TRANSIT' => 'PICKUP_SCHEDULED', 'WAREHOUSE_RECEIVED' => 'IN_TRANSIT', 'RETURN_IN_TRANSIT' => 'RETURN_PENDING', 'RETURNED' => 'RETURN_IN_TRANSIT'];
            $direction=in_array($data['status'],['RETURN_IN_TRANSIT','RETURNED'])?'RETURN':'INBOUND';
            $carrier=\App\Models\CarrierShipment::where('trade_request_id',$id)->where('direction',$direction)->where('status','!=','CANCELLED')->orderByDesc('attempt')->first();
            if($data['status']==='IN_TRANSIT'&&config('shipping.mode')==='ghn_staging'&&$tradeIn->delivery_method===LogisticsService::DELIVERY_DOOR_TO_DOOR)throw ValidationException::withMessages(['shipping'=>['Hồ sơ lấy máy tại nhà dùng GHN staging. Tạo vận đơn và đồng bộ GHN để ghi nhận đã lấy máy.']]);
            if($carrier){
                if($data['status']!=='WAREHOUSE_RECEIVED')throw ValidationException::withMessages(['shipping'=>['Hồ sơ dùng GHN. Đồng bộ vận đơn để cập nhật vận chuyển; không xác nhận thủ công.']]);
                if($carrier->status!=='DELIVERED')throw ValidationException::withMessages(['shipping'=>['GHN chưa xác nhận giao kiện đến kho. Không thể ghi nhận đã nhận máy.']]);
                $expected['WAREHOUSE_RECEIVED']='WAREHOUSE_ARRIVED';
            }
            if ($tradeIn->logistics_status !== $expected[$data['status']]) {
                throw ValidationException::withMessages(['status' => ['Trạng thái đã thay đổi hoặc chưa đủ điều kiện chuyển bước.']]);
            }

            return $logistics->updateLogisticsStatus($tradeIn, $data['status'], $data['note']);
        });

        return $this->successResponse($result);
    }

    public function inspect(Request $request, string $id, InspectorService $inspector)
    {
        $data = $request->validate([
            'final_price' => 'required|numeric|min:0', 'policy_id' => 'required|integer|exists:grading_policies,policy_id',
            'results' => 'required|array|min:1|max:20', 'results.*.component_name' => 'required|string|max:100',
            'results.*.pass_status' => 'required|boolean', 'results.*.note' => 'required|string|max:1000',
        ]);
        $offer = DB::transaction(function () use ($request, $id, $data, $inspector) {
            $tradeIn = TradeInRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($tradeIn->logistics_status, [LogisticsService::STATUS_WAREHOUSE_RECEIVED, LogisticsService::STATUS_IN_INSPECTION], true)) {
                throw ValidationException::withMessages(['status' => ['Cần xác nhận đã nhận máy tại kho trước khi phát hành kết quả kiểm định.']]);
            }
            $inspection = $tradeIn->logistics_status === LogisticsService::STATUS_IN_INSPECTION ? $tradeIn->latestInspection : $inspector->startInspection($id, $request->user()->user_id);
            abort_unless($request->user()->hasRole('ADMIN') || $inspection->inspector_id === $request->user()->user_id, 403);
            $inspector->submitTestResults($inspection->inspection_id, $data['results']);
            $policy = GradingPolicy::findOrFail($data['policy_id']);
            $inspector->assessGrade($inspection->inspection_id, $policy->policy_id, $policy->grade_code);

            return $inspector->issueValuation($inspection->inspection_id, (float) $data['final_price'], 48, $request->user()->user_id);
        });

        return $this->successResponse($offer, 'Đã lưu biên bản kiểm định và gửi báo giá chính thức cho khách.', 201);
    }
}
