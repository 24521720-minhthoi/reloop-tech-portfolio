<?php

namespace App\Repositories\Eloquent;

use App\Models\Acquisition;
use App\Models\CustodyRecord;
use App\Models\DeviceIdentifier;
use App\Models\DevicePassport;
use App\Models\DeviceUnit;
use App\Models\GradeAssessment;
use App\Models\Inspection;
use App\Models\LifecycleCycle;
use App\Models\PassportVersion;
use App\Models\Payout;
use App\Models\QuoteDecision;
use App\Models\TestResult;
use App\Models\TradeInRequest;
use App\Models\Valuation;
use App\Repositories\Contracts\TradeInRepositoryInterface;
use App\Services\LogisticsService;
use App\Services\ValuationService;
use App\Events\{InspectionChatMessageSent, TradeInQuoteUpdated};
use App\Services\SupportRealtime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TradeInRepository implements TradeInRepositoryInterface
{
    public function __construct(
        protected ?ValuationService $valuationService = null,
        protected ?LogisticsService $logisticsService = null
    ) {
        $this->valuationService = $valuationService ?? app(ValuationService::class);
        $this->logisticsService = $logisticsService ?? app(LogisticsService::class);
    }

    public function getPendingQueue(): Collection
    {
        return TradeInRequest::with(['user', 'productModel', 'evidences'])
            ->whereIn('status', ['SUBMITTED', 'RECEIVED', 'INSPECTING'])
            ->latest()
            ->get();
    }

    public function findRequestById(string $requestId): ?TradeInRequest
    {
        return TradeInRequest::with([
            'user',
            'productModel',
            'evidences',
            'inspections.testResults',
            'inspections.gradeAssessments',
            'inspections.valuations.acquisition.payouts',
        ])->find($requestId);
    }

    public function findValuationById(string $valuationId): ?Valuation
    {
        return Valuation::with([
            'inspection.tradeInRequest.user',
            'inspection.tradeInRequest.productModel',
            'decisions',
            'acquisition.payouts',
        ])->find($valuationId);
    }

    public function findPayoutById(string $payoutId): ?Payout
    {
        return Payout::with([
            'acquisition.valuation.inspection.tradeInRequest.user',
            'acquisition.valuation.inspection.tradeInRequest.productModel',
        ])->find($payoutId);
    }

    public function calculatePreliminaryPrice(int $modelId, array $attributes = []): float
    {
        return $this->valuationService->calculatePreliminaryPrice($modelId, $attributes);
    }

    public function createTradeInRequest(string $userId, array $data): TradeInRequest
    {
        $valuation = $this->valuationService->calculateInstantValuation((int) $data['model_id'], $data);
        $trackingCode = $data['tracking_code'] ?? $this->logisticsService->generateTrackingCode();
        $deliveryMethod = $data['delivery_method'] ?? LogisticsService::DELIVERY_DOOR_TO_DOOR;
        $pickupAddress = $data['pickup_address'] ?? null;
        $pickupContactName = $data['pickup_contact_name'] ?? null;
        $pickupContactPhone = $data['pickup_contact_phone'] ?? null;

        $tradeIn = TradeInRequest::create([
            'user_id' => $userId,
            'model_id' => (int) $data['model_id'],
            'status' => 'SUBMITTED',
            'preliminary_price' => $valuation['preliminary_price'],
            'cosmetic_condition' => $data['cosmetic_condition'] ?? null,
            'screen_status' => $data['screen_status'] ?? null,
            'battery_status' => $data['battery_status'] ?? null,
            'accessories' => $data['accessories'] ?? null,
            'storage_gb' => isset($data['storage_gb']) ? (int) $data['storage_gb'] : null,
            'summary_selections' => $valuation['summary_selections'],
            // Preserve the calculation basis with the questionnaire snapshot.
            'preliminary_basis' => $valuation['explanation'],
            'quote_expires_at' => $valuation['quote_expires_at'],
            'delivery_method' => $deliveryMethod,
            'pickup_address' => $pickupAddress,
            'pickup_contact_name' => $pickupContactName,
            'pickup_contact_phone' => $pickupContactPhone,
            'tracking_code' => $trackingCode,
            'logistics_status' => LogisticsService::STATUS_PICKUP_SCHEDULED,
        ]);

        if (! empty($data['evidences']) && is_array($data['evidences'])) {
            foreach ($data['evidences'] as $evidence) {
                if (is_array($evidence) && ! empty($evidence['media_url'])) {
                    $tradeIn->evidences()->create([
                        'media_url' => $evidence['media_url'],
                        'evidence_type' => $evidence['evidence_type'] ?? 'PHOTO',
                    ]);
                }
            }
        }

        // Tạo mốc lộ trình vận chuyển ban đầu
        $this->logisticsService->recordTrackingEvent(
            $tradeIn,
            LogisticsService::STATUS_PICKUP_SCHEDULED,
            LogisticsService::STATUS_METADATA[LogisticsService::STATUS_PICKUP_SCHEDULED]['title'],
            $deliveryMethod === LogisticsService::DELIVERY_DOOR_TO_DOOR
                ? 'Đã tiếp nhận yêu cầu lấy máy; chờ ReLoop xác nhận vận đơn và lịch tại: '.($pickupAddress ?? 'Địa chỉ khách hàng')
                : 'Khách chọn tự mang hoặc gửi máy đến điểm tiếp nhận đã được ReLoop xác nhận.'
        );

        // Khởi tạo CustodyRecord ở phía người dùng
        CustodyRecord::create([
            'request_id' => $tradeIn->request_id,
            'holder_type' => 'CUSTOMER',
            'holder_id' => $userId,
            'status' => 'IN_CUSTODY',
        ]);

        return $tradeIn->load(['productModel.brand', 'productModel.category', 'evidences', 'trackings']);
    }

    public function createInspection(array $data): Inspection
    {
        return Inspection::create($data);
    }

    public function addTestResult(string $inspectionId, array $resultData): void
    {
        TestResult::create(array_merge($resultData, ['inspection_id' => $inspectionId]));
    }

    public function recordGradeAssessment(string $inspectionId, int $policyId, string $gradeCode): void
    {
        GradeAssessment::create([
            'inspection_id' => $inspectionId,
            'policy_id' => $policyId,
            'grade_code' => $gradeCode,
        ]);
    }

    public function createValuation(string $inspectionId, float $finalPrice, int $validHours = 48): Valuation
    {
        return Valuation::create([
            'inspection_id' => $inspectionId,
            'final_price' => $finalPrice,
            'expired_at' => now()->addHours($validHours),
            'status' => 'PENDING',
        ]);
    }

    public function respondToValuation(string $identifier, string $decision, string $userId, ?string $reason = null, array $returnDetails = [], ?string $expectedValuationId = null): array
    {
        $identifiedQuote = Valuation::find($identifier);
        $tradeInRequest = $identifiedQuote ? $identifiedQuote->inspection->tradeInRequest : TradeInRequest::find($identifier);
        if (! $tradeInRequest) {
            throw ValidationException::withMessages([
                'trade_in' => ['Không tìm thấy thông tin báo giá hoặc yêu cầu thu mua tương ứng.'],
            ]);
        }
        abort_unless($tradeInRequest->user_id === $userId, 403, 'Chỉ chủ thiết bị được xác nhận báo giá.');
        $expectedValuationId ??= $identifiedQuote?->valuation_id;

        $decisionUpper = strtoupper(trim($decision));
        if (! in_array($decisionUpper, ['ACCEPT', 'REJECT'], true)) {
            throw ValidationException::withMessages([
                'decision' => ['Quyết định phản hồi phải là ACCEPT hoặc REJECT.'],
            ]);
        }

        $result = DB::transaction(function () use ($tradeInRequest, $expectedValuationId, $decisionUpper, $reason, $returnDetails) {
            $tradeInRequest = TradeInRequest::whereKey($tradeInRequest->request_id)->lockForUpdate()->firstOrFail();
            $valuation = $tradeInRequest->valuations()->orderByDesc('revision_number')->lockForUpdate()->first();
            if (! $valuation) throw ValidationException::withMessages(['valuation' => ['Hồ sơ chưa có báo giá sau kiểm định.']]);
            // Legacy request-only clients remain valid for the first quote, never a revision.
            if (($expectedValuationId && $expectedValuationId !== $valuation->valuation_id) || (! $expectedValuationId && $valuation->revision_number > 1)) {
                throw ValidationException::withMessages(['valuation' => ['Báo giá đã được điều chỉnh. Vui lòng tải lại và xác nhận đúng phiên bản mới nhất.']]);
            }
            if (! in_array($tradeInRequest->status, ['VALUATED', 'VALUED', 'EXPIRED'], true) || $tradeInRequest->logistics_status !== LogisticsService::STATUS_FINAL_QUOTE_PENDING || ! in_array($valuation->status, ['PENDING', 'EXPIRED'], true)) {
                throw ValidationException::withMessages(['valuation' => ['Báo giá đã được phản hồi hoặc đã hết hạn. Vui lòng tải lại yêu cầu.']]);
            }
            if ($valuation->expired_at <= now() || $valuation->status === 'EXPIRED') {
                $valuation->update(['status' => 'EXPIRED']);
                $tradeInRequest->update(['status' => 'EXPIRED']);
                DB::afterCommit(fn () => SupportRealtime::emit(new TradeInQuoteUpdated($tradeInRequest->request_id)));
                return ['expired' => true];
            }
            DB::afterCommit(function () use ($tradeInRequest) {
                SupportRealtime::emit(new TradeInQuoteUpdated($tradeInRequest->request_id));
                SupportRealtime::emit(new InspectionChatMessageSent($tradeInRequest->request_id));
            });
            if ($decisionUpper === 'ACCEPT') {
                QuoteDecision::create([
                    'valuation_id' => $valuation->valuation_id,
                    'user_decision' => 'ACCEPT',
                    'audit_note' => 'Chủ thiết bị xác nhận báo giá phiên bản '.$valuation->revision_number.', số tiền '.$valuation->final_price.'đ.',
                    'decided_at' => now(),
                ]);

                $valuation->update(['status' => 'ACCEPTED']);
                $tradeInRequest->update(['status' => 'ACCEPTED']);

                $acquisition = Acquisition::create([
                    'valuation_id' => $valuation->valuation_id,
                    'acquired_at' => now(),
                    'status' => 'ACQUIRED',
                ]);

                $payout = Payout::create([
                    'acquisition_id' => $acquisition->acquisition_id,
                    'amount' => $valuation->final_price,
                    'status' => 'PENDING',
                    'beneficiary' => $tradeInRequest->payout_details,
                    'details_version' => (int)$tradeInRequest->payout_details_version,
                ]);
                app(\App\Services\TradeInPayoutService::class)->event($tradeInRequest,$tradeInRequest->user_id,'OFFER_ACCEPTED','Người bán chấp nhận báo giá phiên bản '.$valuation->revision_number.'. Khoản chi đang chờ thực hiện.',$payout);

                return [
                    'decision' => $decisionUpper,
                    'valuation' => $valuation->fresh(),
                    'trade_in_request' => $tradeInRequest->fresh(),
                    'acquisition' => $acquisition,
                    'payout' => $payout,
                ];
            }

            // REJECT: Kích hoạt luồng trả hàng ngược Shopee Reverse Logistics
            $rejectionReason = $reason ?: 'Khách hàng không đồng ý mức giá định giá cuối cùng.';
            $auditNote = sprintf(
                'Khách hàng REJECT định giá %s. Tự động kích hoạt luồng trả hàng ngược Shopee Reverse Logistics. Thời gian: %s.',
                $valuation->valuation_id,
                now()->toIso8601String()
            );

            QuoteDecision::create([
                'valuation_id' => $valuation->valuation_id,
                'user_decision' => 'REJECT',
                'rejection_reason' => $rejectionReason,
                'audit_note' => $auditNote,
                'decided_at' => now(),
            ]);

            $valuation->update(['status' => 'REJECTED']);
            $tradeInRequest->update(['status' => 'REJECTED']);

            $reverseShipment = $this->logisticsService->processReverseLogistics(
                $tradeInRequest,
                $valuation,
                $rejectionReason,
                $returnDetails
            );

            return [
                'decision' => $decisionUpper,
                'valuation' => $valuation->fresh(),
                'trade_in_request' => $tradeInRequest->fresh(),
                'reverse_shipment' => $reverseShipment,
            ];
        }, 3);
        if ($result['expired'] ?? false) throw ValidationException::withMessages(['valuation' => ['Báo giá đã hết hạn. Vui lòng liên hệ bộ phận thu mua để xem xét và phát hành báo giá mới.']]);
        return $result;
    }

    public function getPayouts(?string $status = null): Collection
    {
        $query = Payout::with([
            'acquisition.valuation.inspection.tradeInRequest.user',
            'acquisition.valuation.inspection.tradeInRequest.productModel',
            'acquisition.valuation.inspection.gradeAssessments',
        ])->latest();

        if ($status) {
            $query->where('status', strtoupper($status));
        }

        return $query->get()->each(function (Payout $payout) {
            $details = $payout->beneficiary;
            $payout->setAttribute('beneficiary_ready', filled($details));
            $payout->setAttribute('bank_summary', $details ? $details['bank_name'].' · ****'.substr($details['account_number'],-4) : null);
        });
    }

    public function approvePayout(string $payoutId, string $adminId, array $deviceData = []): array
    {
        return DB::transaction(function () use ($payoutId, $adminId, $deviceData) {
            $identified = Payout::with('acquisition.valuation')->findOrFail($payoutId);
            $trade = TradeInRequest::whereKey($identified->acquisition->valuation->request_id)->lockForUpdate()->firstOrFail();
            $payout = Payout::with([
                'acquisition.valuation.inspection.tradeInRequest.productModel',
                'acquisition.valuation.inspection.gradeAssessments',
            ])->lockForUpdate()->findOrFail($payoutId);

            if ($payout->status === 'PAID_OUT' && $payout->device_unit_id &&
                ($deviceData['payment_reference'] ?? null) === $payout->payment_reference &&
                ($deviceData['preparation_token'] ?? null) === $payout->preparation_token &&
                (int)($deviceData['amount'] ?? 0) === (int)$payout->amount &&
                $payout->prepared_by === $adminId &&
                DeviceIdentifier::where('device_unit_id',$payout->device_unit_id)->where('serial_number',$deviceData['serial_number'] ?? '')->where('imei',$deviceData['imei'] ?? null)->exists()) {
                return ['payout'=>$payout->fresh(),'trade_in_request'=>$trade,'device_unit'=>DeviceUnit::findOrFail($payout->device_unit_id),'is_duplicate'=>true];
            }
            if ($payout->status !== 'PROCESSING' || $payout->prepared_by !== $adminId || !$payout->beneficiary ||
                !filled($deviceData['preparation_token'] ?? null) || !hash_equals((string)$payout->preparation_token,(string)$deviceData['preparation_token']) ||
                blank($deviceData['payment_reference'] ?? null) || blank($deviceData['serial_number'] ?? null) || (int)($deviceData['amount'] ?? 0) !== (int)$payout->amount ||
                !in_array($deviceData['recipient_confirmed'] ?? null,[true,1,'1'],true) || !in_array($deviceData['transfer_confirmed'] ?? null,[true,1,'1'],true)) {
                throw ValidationException::withMessages([
                    'payout' => ['Cần khóa thông tin nhận tiền, xác nhận đúng người nhận và giao dịch đã chuyển thành công trước khi ghi nhận chi trả.'],
                ]);
            }

            if (Payout::where('payment_reference',$deviceData['payment_reference'])->where('payout_id','!=',$payoutId)->exists()) throw ValidationException::withMessages(['payment_reference'=>['Mã giao dịch đã được dùng cho khoản chi khác.']]);
            if (DeviceIdentifier::where('serial_number',$deviceData['serial_number'])->exists() || (!empty($deviceData['imei']) && DeviceIdentifier::where('imei',$deviceData['imei'])->exists())) throw ValidationException::withMessages(['serial_number'=>['Serial hoặc IMEI đã được nhập kho. Kiểm tra lại thiết bị.']]);

            $accepted = $payout->acquisition?->valuation;
            $latestId = $trade?->valuations()->orderByDesc('revision_number')->value('valuation_id');
            if (! $trade || $trade->status !== 'ACCEPTED' || $accepted->status !== 'ACCEPTED' || $latestId !== $accepted->valuation_id || (int) $payout->amount !== (int) $accepted->final_price) {
                throw ValidationException::withMessages(['payout' => ['Khoản chi phải khớp báo giá mới nhất đã được chủ thiết bị xác nhận.']]);
            }

            // 1. Mark Payout PAID_OUT
            $payout->update(['status' => 'PAID_OUT', 'payment_reference' => $deviceData['payment_reference'] ?? null, 'paid_at' => now(), 'approved_by' => $adminId]);

            // 2. Mark Acquisition COMPLETED
            $acquisition = $payout->acquisition;
            if ($acquisition) {
                $acquisition->update(['status' => 'COMPLETED']);
            }

            // 3. Mark TradeInRequest PAID_OUT
            $tradeInRequest = $acquisition?->valuation?->inspection?->tradeInRequest;
            if ($tradeInRequest) {
                $tradeInRequest->update(['status' => 'PAID_OUT']);
                DB::afterCommit(fn () => \App\Services\SupportRealtime::emit(new \App\Events\InspectionChatMessageSent($tradeInRequest->request_id)));
            }

            // 4. Create new DeviceUnit into inventory (IN_STOCK)
            $deviceUnit = DeviceUnit::create([
                'model_id' => $tradeInRequest->model_id,
                'ownership_status' => 'COMPANY',
                'physical_status' => 'IN_STOCK',
            ]);
            $payout->update(['device_unit_id'=>$deviceUnit->device_unit_id]);
            app(\App\Services\TradeInPayoutService::class)->event($trade,$adminId,'PAYMENT_RECONCILED','Quản trị viên xác nhận đã chuyển đúng khoản chi và lưu mã đối soát ngân hàng.',$payout);
            app(\App\Services\LogisticsService::class)->recordTrackingEvent($trade, 'PAID_OUT', 'Đã chi trả tiền thu mua', 'Đã đối soát khoản chi theo báo giá được người bán xác nhận.');

            // 5. Create DeviceIdentifier
            $serialNumber = $deviceData['serial_number'] ?? ('SN-'.strtoupper(Str::random(10)));
            $imei = $deviceData['imei'] ?? null;
            $identifier = DeviceIdentifier::create([
                'device_unit_id' => $deviceUnit->device_unit_id,
                'serial_number' => $serialNumber,
                'imei' => $imei,
            ]);

            // 6. Start LifecycleCycle
            $cycle = LifecycleCycle::create([
                'device_unit_id' => $deviceUnit->device_unit_id,
                'cycle_number' => 1,
                'current_stage' => 'IN_STOCK',
            ]);

            // 7. Record CustodyRecord
            $custody = CustodyRecord::create([
                'device_unit_id' => $deviceUnit->device_unit_id,
                'holder_type' => 'WAREHOUSE',
                'holder_id' => $adminId,
            ]);

            // 8. Create DevicePassport & PassportVersion
            $gradeAssessment = $acquisition?->valuation?->inspection?->gradeAssessments()->latest()->first();
            $gradeCode = $gradeAssessment ? $gradeAssessment->grade_code : 'GRADE_A';

            $passport = DevicePassport::create([
                'device_unit_id' => $deviceUnit->device_unit_id,
                'current_version' => 1,
                'status' => 'VERIFIED',
            ]);

            $passportCode = 'PASS-'.strtoupper(Str::random(8));
            $passportVersion = PassportVersion::create([
                'passport_id' => $passport->passport_id,
                'version_number' => 1,
                'snapshot_data' => [
                    'device_passport_code' => $passportCode,
                    'grade' => $gradeCode,
                    'serial_number' => $serialNumber,
                    'imei' => $imei,
                    'model_name' => $tradeInRequest?->productModel?->model_name ?? 'Smartphone',
                    'acquired_price' => (float) $payout->amount,
                    'origin' => 'TRADE_IN',
                    'trade_in_request_id' => $tradeInRequest?->request_id,
                    'acquisition_id' => $acquisition?->acquisition_id,
                ],
            ]);

            return [
                'payout' => $payout->fresh(),
                'acquisition' => $acquisition?->fresh(),
                'trade_in_request' => $tradeInRequest?->fresh(),
                'device_unit' => $deviceUnit->fresh(),
                'identifier' => $identifier,
                'lifecycle_cycle' => $cycle,
                'custody' => $custody,
                'device_passport' => $passport,
                'passport_version' => $passportVersion,
            ];
        });
    }
}
