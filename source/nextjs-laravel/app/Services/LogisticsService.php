<?php

namespace App\Services;

use App\Models\CustodyRecord;
use App\Models\ReverseShipment;
use App\Models\TradeInRequest;
use App\Models\TradeInTracking;
use App\Models\Valuation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LogisticsService
{
    // Hình thức nhận hàng (Pickup Methods)
    public const DELIVERY_DOOR_TO_DOOR = 'DOOR_TO_DOOR_PICKUP';

    public const DELIVERY_DROP_OFF = 'DROP_OFF';

    // Trạng thái vận đơn (Real-time Tracking Timeline)
    public const STATUS_PICKUP_SCHEDULED = 'PICKUP_SCHEDULED';

    public const STATUS_IN_TRANSIT = 'IN_TRANSIT';

    public const STATUS_WAREHOUSE_RECEIVED = 'WAREHOUSE_RECEIVED';
    public const STATUS_WAREHOUSE_ARRIVED = 'WAREHOUSE_ARRIVED';

    public const STATUS_IN_INSPECTION = 'IN_INSPECTION';

    public const STATUS_FINAL_QUOTE_PENDING = 'FINAL_QUOTE_PENDING';

    // Trạng thái vận đơn trả hàng ngược (Shopee Reverse Logistics)
    public const STATUS_RETURN_PENDING = 'RETURN_PENDING';

    public const STATUS_RETURN_IN_TRANSIT = 'RETURN_IN_TRANSIT';

    public const STATUS_RETURNED = 'RETURNED';

    public const STATUS_METADATA = [
        self::STATUS_WAREHOUSE_ARRIVED => ['title'=>'GHN đã giao kiện đến kho','description'=>'Chờ nhân viên kho kiểm tra niêm phong, đối chiếu thiết bị và xác nhận tiếp nhận.'],
        self::STATUS_PICKUP_SCHEDULED => [
            'title' => 'Đã tiếp nhận yêu cầu giao nhận',
            'description' => 'ReLoop kiểm tra thông tin và xác nhận lịch hoặc điểm tiếp nhận thiết bị.',
        ],
        self::STATUS_IN_TRANSIT => [
            'title' => 'Đang vận chuyển',
            'description' => 'Thiết bị đang được chuyển về trung tâm thẩm định ReLoop Hub.',
        ],
        self::STATUS_WAREHOUSE_RECEIVED => [
            'title' => 'Đã nhập kho ReLoop Hub',
            'description' => 'Trung tâm kiểm định đã tiếp nhận bưu kiện và tiến hành kiểm tra niêm phong.',
        ],
        self::STATUS_IN_INSPECTION => [
            'title' => 'Đang thẩm định kỹ thuật',
            'description' => 'Chuyên gia kỹ thuật đang chạy các bài test chẩn đoán và phân hạng chi tiết.',
        ],
        self::STATUS_FINAL_QUOTE_PENDING => [
            'title' => 'Đã có báo giá cuối cùng',
            'description' => 'Định giá chính xác đã được phát hành, đang chờ khách hàng xác nhận trong 48 giờ.',
        ],
        self::STATUS_RETURN_PENDING => [
            'title' => 'Chờ chuyển hoàn trả hàng',
            'description' => 'Khách hàng từ chối báo giá. ReLoop đang đóng gói niêm phong để gửi trả máy về tận nhà.',
        ],
        self::STATUS_RETURN_IN_TRANSIT => [
            'title' => 'Đang giao trả hàng ngược',
            'description' => 'Shipper đang trên đường giao trả thiết bị về địa chỉ ban đầu của khách hàng.',
        ],
        self::STATUS_RETURNED => [
            'title' => 'Đã hoàn trả thành công',
            'description' => 'Khách hàng đã nhận lại thiết bị nguyên vẹn kèm biên bản kiểm định đối soát.',
        ],
    ];

    /**
     * Tự động sinh mã vận đơn chuẩn ReLoop - Shopee (dạng RLT-SP-XXXXXX).
     */
    public function generateTrackingCode(string $prefix = 'RLT-SP-'): string
    {
        return $prefix.strtoupper(Str::random(6));
    }

    /**
     * Tự động sinh mã vận đơn trả hàng ngược (dạng RLT-REV-XXXXXX).
     */
    public function generateReverseTrackingCode(): string
    {
        return 'RLT-REV-'.strtoupper(Str::random(6));
    }

    /**
     * Khởi tạo vận đơn khi tiếp nhận yêu cầu thu mua C2B.
     */
    public function initializeTradeInShipment(TradeInRequest $tradeInRequest, array $data): TradeInRequest
    {
        $trackingCode = $tradeInRequest->tracking_code ?: $this->generateTrackingCode();
        $deliveryMethod = $data['delivery_method'] ?? self::DELIVERY_DOOR_TO_DOOR;
        $status = self::STATUS_PICKUP_SCHEDULED;

        $tradeInRequest->update([
            'delivery_method' => $deliveryMethod,
            'pickup_address' => $data['pickup_address'] ?? ($tradeInRequest->user?->address ?? 'Địa chỉ khách hàng'),
            'pickup_contact_name' => $data['pickup_contact_name'] ?? ($tradeInRequest->user?->full_name ?? 'Khách hàng'),
            'pickup_contact_phone' => $data['pickup_contact_phone'] ?? ($tradeInRequest->user?->phone ?? '0900000000'),
            'tracking_code' => $trackingCode,
            'logistics_status' => $status,
        ]);

        $this->recordTrackingEvent(
            $tradeInRequest,
            $status,
            $deliveryMethod === self::DELIVERY_DROP_OFF ? 'Chờ bàn giao tại điểm nhận' : 'Chờ xác nhận lịch lấy máy',
            $deliveryMethod === self::DELIVERY_DOOR_TO_DOOR
                ? 'Khách đề nghị lấy máy tại: '.$tradeInRequest->pickup_address.'. Nhân viên sẽ xác nhận lịch trước khi bàn giao.'
                : 'Khách chọn tự gửi thiết bị. Vui lòng xác nhận điểm tiếp nhận với ReLoop trước khi gửi.'
        );

        return $tradeInRequest;
    }

    /**
     * Ghi nhận một mốc lộ trình vận chuyển real-time.
     */
    public function recordTrackingEvent(
        TradeInRequest $tradeInRequest,
        string $status,
        ?string $title = null,
        ?string $description = null,
        ?string $location = null
    ): TradeInTracking {
        $meta = self::STATUS_METADATA[$status] ?? [
            'title' => $status,
            'description' => 'Cập nhật trạng thái logistics: '.$status,
        ];

        return TradeInTracking::create([
            'request_id' => $tradeInRequest->request_id,
            'tracking_code' => $tradeInRequest->tracking_code ?? $this->generateTrackingCode(),
            'status' => $status,
            'title' => $title ?? $meta['title'],
            'description' => $description ?? $meta['description'],
            'location' => $location ?? 'Trung tâm xử lý ReLoop Hub',
            'event_time' => Carbon::now(),
        ]);
    }

    /**
     * Cập nhật trạng thái lộ trình vận đơn.
     */
    public function updateLogisticsStatus(
        TradeInRequest $tradeInRequest,
        string $newStatus,
        ?string $note = null,
        ?string $location = null
    ): TradeInRequest {
        return DB::transaction(function () use ($tradeInRequest, $newStatus, $note, $location) {
            $tradeInRequest->update(['logistics_status' => $newStatus]);

            if (in_array($newStatus, [self::STATUS_RETURN_IN_TRANSIT, self::STATUS_RETURNED], true)) {
                $tradeInRequest->reverseShipment?->update(array_filter([
                    'status' => $newStatus,
                    'shipped_at' => $newStatus === self::STATUS_RETURN_IN_TRANSIT ? now() : null,
                    'delivered_at' => $newStatus === self::STATUS_RETURNED ? now() : null,
                ]));
                if ($newStatus === self::STATUS_RETURNED) {
                    CustodyRecord::where('request_id', $tradeInRequest->request_id)->latest()->first()?->update(['holder_type' => 'CUSTOMER', 'status' => 'RETURNED']);
                }
            }

            $this->recordTrackingEvent(
                $tradeInRequest,
                $newStatus,
                self::STATUS_METADATA[$newStatus]['title'] ?? $newStatus,
                $note ?? (self::STATUS_METADATA[$newStatus]['description'] ?? null),
                $location
            );

            // Cập nhật hoặc ghi nhận CustodyRecord tương ứng
            if (in_array($newStatus, [self::STATUS_WAREHOUSE_RECEIVED, self::STATUS_IN_INSPECTION], true)) {
                $custody = CustodyRecord::where('request_id', $tradeInRequest->request_id)->latest()->first();
                if (! $custody) {
                    CustodyRecord::create([
                        'request_id' => $tradeInRequest->request_id,
                        'holder_type' => $newStatus === self::STATUS_IN_INSPECTION ? 'INSPECTOR' : 'WAREHOUSE',
                        'holder_id' => $tradeInRequest->user_id,
                        'status' => 'IN_CUSTODY',
                    ]);
                } else {
                    $custody->update([
                        'holder_type' => $newStatus === self::STATUS_IN_INSPECTION ? 'INSPECTOR' : 'WAREHOUSE',
                        'status' => 'IN_CUSTODY',
                    ]);
                }
            }

            DB::afterCommit(fn () => SupportRealtime::emit(new \App\Events\InspectionChatMessageSent($tradeInRequest->request_id)));
            return $tradeInRequest->fresh();
        });
    }

    /**
     * Xử lý luồng trả hàng ngược (Shopee Reverse Logistics) khi khách hàng bấm REJECT.
     */
    public function processReverseLogistics(
        TradeInRequest $tradeInRequest,
        Valuation $valuation,
        ?string $rejectionReason = null,
        array $returnDetails = []
    ): ReverseShipment {
        return DB::transaction(function () use ($tradeInRequest, $valuation, $rejectionReason, $returnDetails) {
            $reason = $rejectionReason ?: 'Khách hàng từ chối mức báo giá thẩm định cuối cùng.';
            $reverseTrackingCode = $this->generateReverseTrackingCode();

            // 1. Chuyển trạng thái CustodyRecord thành RETURN_PENDING
            $custody = CustodyRecord::where('request_id', $tradeInRequest->request_id)->latest()->first();
            if ($custody) {
                $custody->update(['status' => self::STATUS_RETURN_PENDING]);
            } else {
                $custody = CustodyRecord::create([
                    'request_id' => $tradeInRequest->request_id,
                    'holder_type' => 'LOGISTICS_REVERSE',
                    'holder_id' => $tradeInRequest->user_id,
                    'status' => self::STATUS_RETURN_PENDING,
                ]);
            }

            // 2. Tạo đơn trả hàng ngược ReverseShipment
            $returnAddress = ($returnDetails['return_address'] ?? null) ?: $tradeInRequest->pickup_address
                ?: ($tradeInRequest->user?->address ?: 'Địa chỉ đăng ký của khách hàng');
            $recipientName = ($returnDetails['return_contact_name'] ?? null) ?: $tradeInRequest->pickup_contact_name
                ?: ($tradeInRequest->user?->full_name ?: 'Khách hàng');
            $recipientPhone = ($returnDetails['return_contact_phone'] ?? null) ?: $tradeInRequest->pickup_contact_phone
                ?: ($tradeInRequest->user?->phone ?: '0900000000');

            $auditNote = sprintf(
                'Đối soát luồng trả hàng ngược: Khách hàng REJECT định giá %s (định giá: %s đ). Mã vận đơn trả: %s. Lý do: %s. Thời gian kích hoạt: %s.',
                $valuation->valuation_id,
                number_format((float) $valuation->final_price, 0, ',', '.'),
                $reverseTrackingCode,
                $reason,
                now()->toIso8601String()
            );

            $reverseShipment = ReverseShipment::create([
                'request_id' => $tradeInRequest->request_id,
                'valuation_id' => $valuation->valuation_id,
                'tracking_code' => $reverseTrackingCode,
                'carrier_name' => 'ReLoop Logistics',
                'recipient_name' => $recipientName,
                'recipient_phone' => $recipientPhone,
                'return_address' => $returnAddress,
                'rejection_reason' => $reason,
                'status' => self::STATUS_RETURN_PENDING,
                'audit_note' => $auditNote,
            ]);

            // 3. Cập nhật logistics_status của TradeInRequest & ghi vết timeline
            $tradeInRequest->update(['logistics_status' => self::STATUS_RETURN_PENDING]);

            $this->recordTrackingEvent(
                $tradeInRequest,
                self::STATUS_RETURN_PENDING,
                'Đã tạo đơn trả hàng ngược về khách hàng',
                "Đã tạo hồ sơ chuyển hoàn nội bộ {$reverseTrackingCode}. Bộ phận vận hành sẽ bố trí giao trả đến: {$returnAddress}."
            );

            return $reverseShipment;
        });
    }

    /**
     * Tra cứu lộ trình vận chuyển máy (Tracking Timeline).
     */
    public function getTrackingTimeline(string $identifier): array
    {
        $tradeIn = TradeInRequest::with(['trackings', 'user', 'productModel.brand', 'reverseShipment'])
            ->where('request_id', $identifier)
            ->orWhere('tracking_code', $identifier)
            ->first();

        if (! $tradeIn) {
            // Thử tìm theo mã vận đơn trả hàng ngược
            $reverseShipment = ReverseShipment::with('tradeInRequest.trackings')->where('tracking_code', $identifier)->first();
            if ($reverseShipment && $reverseShipment->tradeInRequest) {
                $tradeIn = $reverseShipment->tradeInRequest;
            } else {
                throw ValidationException::withMessages([
                    'tracking' => ['Không tìm thấy thông tin vận đơn hoặc yêu cầu thu mua với mã: '.$identifier],
                ]);
            }
        }

        $events = $tradeIn->trackings->map(function ($event) {
            return [
                'status' => $event->status,
                'title' => $event->title,
                'description' => $event->description,
                'location' => $event->location,
                'event_time' => $event->event_time->toIso8601String(),
            ];
        });

        return [
            'request_id' => $tradeIn->request_id,
            'tracking_code' => $tradeIn->tracking_code,
            'delivery_method' => $tradeIn->delivery_method,
            'current_status' => $tradeIn->status === 'PAID_OUT' ? 'PAID_OUT' : $tradeIn->logistics_status,
            'pickup_address' => $tradeIn->pickup_address,
            'pickup_contact_name' => $tradeIn->pickup_contact_name,
            'pickup_contact_phone' => $tradeIn->pickup_contact_phone,
            'model_name' => $tradeIn->productModel?->model_name,
            'timeline' => $events,
            'reverse_shipment' => $tradeIn->reverseShipment ? [
                'tracking_code' => $tradeIn->reverseShipment->tracking_code,
                'carrier_name' => $tradeIn->reverseShipment->carrier_name,
                'status' => $tradeIn->reverseShipment->status,
                'recipient_name' => $tradeIn->reverseShipment->recipient_name,
                'return_address' => $tradeIn->reverseShipment->return_address,
                'rejection_reason' => $tradeIn->reverseShipment->rejection_reason,
                'audit_note' => $tradeIn->reverseShipment->audit_note,
            ] : null,
        ];
    }
}
