<?php

namespace App\Services;

use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\Inspection;
use App\Models\PassportVersion;
use App\Models\TradeInRequest;
use App\Models\GradingPolicy;
use App\Models\User;
use App\Events\TradeInQuoteUpdated;
use Illuminate\Validation\ValidationException;
use App\Repositories\Contracts\TradeInRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InspectorService
{
    public function __construct(
        protected TradeInRepositoryInterface $tradeInRepository
    ) {}

    /**
     * Get list of trade-in requests awaiting inspection.
     */
    public function getPendingQueue(): Collection
    {
        return $this->tradeInRepository->getPendingQueue();
    }

    /**
     * Start an inspection on a trade-in request.
     */
    public function startInspection(string $requestId, string $inspectorId): Inspection
    {
        $request = TradeInRequest::findOrFail($requestId);
        if(\App\Models\CarrierShipment::where('trade_request_id',$requestId)->where('direction','INBOUND')->where('status','!=','CANCELLED')->exists()&&$request->logistics_status!==LogisticsService::STATUS_WAREHOUSE_RECEIVED)throw ValidationException::withMessages(['shipping'=>['Kho phải xác nhận đúng thiết bị sau khi GHN giao kiện trước khi bắt đầu kiểm định.']]);
        if ($request->valuations()->exists()) throw ValidationException::withMessages(['valuation' => ['Hồ sơ đã có báo giá. Hãy xem kết quả và lịch sử báo giá thay vì bắt đầu lại kiểm định.']]);
        $request->update(['status' => 'INSPECTING']);

        app(LogisticsService::class)->updateLogisticsStatus(
            $request,
            LogisticsService::STATUS_IN_INSPECTION,
            'Kỹ thuật viên đã tiếp nhận máy và bắt đầu thẩm định chẩn đoán chi tiết.'
        );

        return $this->tradeInRepository->createInspection([
            'request_id' => $requestId,
            'inspector_id' => $inspectorId,
            'status' => 'IN_PROGRESS',
        ]);
    }

    /**
     * Submit diagnostic test results for an inspection.
     */
    public function submitTestResults(string $inspectionId, array $results): void
    {
        foreach ($results as $item) {
            $this->tradeInRepository->addTestResult($inspectionId, [
                'component_name' => $item['component_name'],
                'pass_status' => (bool) $item['pass_status'],
                'note' => $item['note'] ?? null,
            ]);
        }
    }

    /**
     * Grade device according to grading policy.
     */
    public function assessGrade(string $inspectionId, int $policyId, string $gradeCode): void
    {
        $policy = GradingPolicy::findOrFail($policyId);
        if ($policy->grade_code !== $gradeCode || ! array_key_exists($gradeCode, GradingPolicy::definitions())) {
            throw ValidationException::withMessages([
                'grade_code' => ['Mã phân hạng không khớp với policy đã chọn.'],
            ]);
        }

        $this->tradeInRepository->recordGradeAssessment($inspectionId, $policyId, $gradeCode);
    }

    /**
     * Issue valuation with 48 hours validity.
     */
    public function issueValuation(string $inspectionId, float $finalPrice, int $validHours = 48, ?string $issuerId = null): mixed
    {
        return DB::transaction(function () use ($inspectionId, $finalPrice, $validHours, $issuerId) {
            $inspection = Inspection::findOrFail($inspectionId);
            $trade = TradeInRequest::whereKey($inspection->request_id)->lockForUpdate()->firstOrFail();
            $issuer = User::findOrFail($issuerId ?? $inspection->inspector_id);
            abort_unless($issuer->status === 'ACTIVE' && ($issuer->hasRole('ADMIN') || ($issuer->hasRole('INSPECTOR') && $inspection->inspector_id === $issuer->user_id)), 403);
            if ($trade->valuations()->exists() || ! in_array($trade->status, ['INSPECTING', 'RECEIVED'], true) || $trade->logistics_status !== LogisticsService::STATUS_IN_INSPECTION) {
                throw ValidationException::withMessages(['valuation' => ['Chỉ phát hành báo giá đầu tiên cho hồ sơ đang kiểm định. Điều chỉnh báo giá đã phát hành cần quản trị viên thực hiện qua chức năng điều chỉnh giá.']]);
            }
            $valuation = $this->tradeInRepository->createValuation($inspectionId, $finalPrice, $validHours);
            $valuation->update(['issued_by' => $issuer->user_id, 'issuer_name' => $issuer->full_name]);
            $inspection->update(['status' => 'COMPLETED']);
            $trade->update(['status' => 'VALUATED']);

            app(LogisticsService::class)->updateLogisticsStatus(
                $trade,
                LogisticsService::STATUS_FINAL_QUOTE_PENDING,
                'Đã phát hành báo giá sau kiểm định, chờ khách hàng xác nhận trong '.$validHours.' giờ.'
            );
            DB::afterCommit(fn () => SupportRealtime::emit(new TradeInQuoteUpdated($trade->request_id)));
            return $valuation;
        });
    }

    /**
     * Issue or update a Device Passport with version snapshot.
     */
    public function createPassportSnapshot(string $deviceUnitId, array $snapshotData): PassportVersion
    {
        return DB::transaction(function () use ($deviceUnitId, $snapshotData) {
            $gradeCode = $snapshotData['grade_code'] ?? $snapshotData['grade'] ?? null;
            $snapshotData = array_merge($snapshotData, GradingPolicy::detailsFor($gradeCode));

            $passport = DevicePassport::firstOrCreate(
                ['device_unit_id' => $deviceUnitId],
                ['current_version' => 1, 'status' => 'VERIFIED']
            );

            $newVersionNumber = $passport->versions()->count() + 1;
            $passport->update(['current_version' => $newVersionNumber]);

            return PassportVersion::create([
                'passport_id' => $passport->passport_id,
                'version_number' => $newVersionNumber,
                'snapshot_data' => $snapshotData,
            ]);
        });
    }
}
