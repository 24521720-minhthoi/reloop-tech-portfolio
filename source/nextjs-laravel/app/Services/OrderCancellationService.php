<?php
namespace App\Services;

use App\Models\{Listing, Order, OrderCancellation, OrderReturn, PaymentTransaction, Reservation, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderCancellationService
{
    public const REASONS = ['WRONG_ITEM', 'CHANGE_DETAILS', 'CHANGE_MIND', 'PAYMENT_ISSUE', 'OTHER'];

    public static function mode(Order $order): ?string
    {
        if ($order->cancellation || in_array($order->status, ['CANCELLED', 'EXPIRED', 'COMPLETED', 'DELIVERED', 'REFUNDED', 'REFUND_PENDING'], true)) return null;
        $shipping = $order->fulfillment?->status ?? 'UNFULFILLED';
        if ($shipping === 'DELIVERED') return null;
        if(\App\Models\CarrierShipment::where('order_id',$order->order_id)->whereNotIn('status',['CANCELLED','RETURNED','RETURN_RECONCILED'])->exists())return 'CARRIER_REVIEW';
        if ($shipping === 'SHIPPED' || $order->status === 'SHIPPED') return 'CARRIER_REVIEW';
        return in_array($order->status, ['PENDING_PAYMENT', 'CONFIRMED']) ? 'IMMEDIATE' : ($order->status === 'PAID' ? 'REVIEW' : null);
    }

    private function fail(string $message): never { throw ValidationException::withMessages(['cancellation' => [$message]]); }
    private function event(OrderCancellation $case, string $status, string $note, string $actor): void
    {
        $events = $case->events ?? []; $events[] = ['status' => $status, 'note' => $note, 'actor' => $actor, 'at' => now()->toIso8601String()];
        $case->update(['events' => $events]);
        app(AfterSalesMailService::class)->notify('cancel:'.$case->cancellation_id.':'.count($events), $case->order, 'Cập nhật hủy đơn / hoàn tiền', $note, '/orders');
    }

    public function request(User $buyer, string $id, array $data): OrderCancellation
    {
        return DB::transaction(function () use ($buyer, $id, $data) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($order->buyer_id === $buyer->user_id, 403);
            if ($order->cancellation) {
                if ($order->cancellation->status !== 'REJECTED') return $order->cancellation;
                $this->fail('Yêu cầu hủy đã bị từ chối. Mỗi đơn chỉ gửi một yêu cầu hủy; bạn có thể liên hệ hỗ trợ.');
            }
            $mode = self::mode($order);
            if (! $mode) $this->fail('Đơn không còn đủ điều kiện yêu cầu hủy. Nếu đã nhận hàng, hãy sử dụng Trả hàng / Hoàn tiền.');
            if (OrderReturn::where('order_id', $id)->whereNotIn('status', ['REJECTED', 'CANCELLED'])->exists()) $this->fail('Đơn đang có hồ sơ trả hàng/hoàn tiền; cần xử lý hồ sơ đó trước.');
            if ($mode === 'IMMEDIATE' && $order->payments()->whereIn('status', ['PAID', 'REFUND_PENDING', 'REFUNDED'])->exists()) $this->fail('Thanh toán vừa thay đổi. Vui lòng tải lại đơn hàng hoặc liên hệ hỗ trợ.');
            $case = OrderCancellation::create(['order_id' => $id, 'user_id' => $buyer->user_id, 'mode' => $mode, 'status' => $mode === 'IMMEDIATE' ? 'APPROVED' : 'REQUESTED', 'reason' => $data['reason'], 'note' => $data['note'] ?? null, 'events' => []]);
            $this->event($case, $case->status, $data['note'] ?? 'Khách chọn lý do: '.$data['reason'], $buyer->full_name);
            if ($mode === 'IMMEDIATE') {
                $order->update(['status' => 'CANCELLED']);
                app(LearningService::class)->restore($id);
                app(WalletCheckoutService::class)->refund($order, 'cancel:'.$id);
                $case->update(['reviewed_at' => now(), 'review_note' => 'Tự động hủy đơn chưa thanh toán.']);
                $this->release($order, false);
                $order->payments()->whereIn('status', ['PENDING', 'FAILED'])->update(['status' => 'CANCELLED']);
                PaymentTransaction::whereHas('payment', fn ($q) => $q->where('order_id', $id))->whereIn('status', ['PENDING', 'FAILED'])->update(['status' => 'CANCELLED']);
            }
            return $case->fresh();
        }, 3);
    }

    public function review(User $admin, string $id, array $data): OrderCancellation
    {
        return DB::transaction(function () use ($admin, $id, $data) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail(); $case = $order->cancellation;
            if (! $case || $case->status !== 'REQUESTED') $this->fail('Yêu cầu hủy đã được xử lý hoặc không tồn tại.');
            if (in_array($order->status, ['CANCELLED', 'COMPLETED', 'DELIVERED', 'REFUNDED'], true) || $order->fulfillment?->status === 'DELIVERED') $this->fail('Trạng thái đơn đã thay đổi. Vui lòng tải lại hồ sơ.');
            $approve = $data['decision'] === 'APPROVE';
            if (!$approve && \App\Models\CarrierShipment::where('order_id',$id)->where(fn($q)=>$q->where('operation','RETURN_REQUESTED')->orWhereIn('status',['RETURNING','RETURNED','RETURN_RECONCILED']))->exists()) $this->fail('Hãng đang xử lý chuyển hoàn. Cần đối soát giao nhận trước khi từ chối yêu cầu hủy.');
            $case->update(['status' => $approve ? 'APPROVED' : 'REJECTED', 'review_note' => $data['note'], 'reviewed_by' => $admin->user_id, 'reviewed_at' => now()]);
            if ($approve) {
                if(\App\Models\CarrierShipment::where('order_id',$id)->whereNotIn('status',['CANCELLED','RETURNED','RETURN_RECONCILED'])->exists())$this->fail('Vận đơn tích hợp chưa được hãng xác nhận hủy/hoàn. Xử lý vận đơn trước khi chấp thuận hủy đơn hàng.');
                $shipped = $order->fulfillment?->status === 'SHIPPED' || $order->status === 'SHIPPED';
                if ($shipped && (empty($data['carrier_confirmed']) || empty($data['carrier_reference']))) $this->fail('Cần xác nhận thực tế của đơn vị vận chuyển và mã tham chiếu dừng giao trước khi chấp thuận.');
                $unpaidCod = $order->payment_method === 'COD' && ! $order->payments()->where('status', 'PAID')->exists();
                if (! $unpaidCod && ! $order->payments()->where('status', 'PAID')->exists()) $this->fail('Chưa đối chiếu được thanh toán thành công của đơn hàng.');
                $case->update(['return_status' => $shipped ? 'RETURNING' : 'NOT_REQUIRED', 'carrier_reference' => $shipped ? $data['carrier_reference'] : null,
                    'refund_amount' => $unpaidCod ? 0 : $order->total_amount, 'refund_status' => $unpaidCod ? 'NOT_REQUIRED' : 'PENDING']);
                $order->update(['status' => 'CANCELLED']);
                app(LearningService::class)->restore($id);
                $order->payments()->where('status', 'PAID')->update(['status' => 'REFUND_PENDING']);
                if ($unpaidCod) $order->payments()->where('status', 'PENDING')->update(['status' => 'CANCELLED']);
                if ($unpaidCod && !$shipped) app(WalletCheckoutService::class)->refund($order, 'cancel:'.$id);
                if (! $shipped) $this->release($order, true);
            }
            $this->event($case, $case->status, $data['note'], $admin->full_name);
            return $case->fresh();
        }, 3);
    }

    public function received(User $admin, string $id, array $data): OrderCancellation
    {
        return DB::transaction(function () use ($admin, $id, $data) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail(); $case = $order->cancellation;
            if (! $case || $case->status !== 'APPROVED' || $case->return_status !== 'RETURNING') $this->fail('Chỉ ghi nhận kho khi đơn hủy đang được vận chuyển hoàn về.');
            $case->update(['return_status' => 'RECEIVED', 'received_at' => now(), 'receipt_reference' => $data['receipt_reference']]);
            $this->release($order, true);
            if ($case->refund_status === 'NOT_REQUIRED') app(WalletCheckoutService::class)->refund($order, 'cancel:'.$id);
            $this->event($case, 'RECEIVED', $data['note'], $admin->full_name);
            return $case->fresh();
        }, 3);
    }

    public function refund(User $admin, string $id, array $data): OrderCancellation
    {
        return DB::transaction(function () use ($admin, $id, $data) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail(); $case = $order->cancellation;
            if (! $case || $case->status !== 'APPROVED' || $case->refund_status !== 'PENDING' || $case->return_status === 'RETURNING') $this->fail('Chỉ đối soát hoàn tiền một lần sau khi yêu cầu được chấp thuận và đã nhận lại hàng nếu có vận chuyển hoàn.');
            if ((int)$case->refund_amount > 0 && empty($data['refund_reference'])) $this->fail('Cần mã giao dịch hoàn tiền thực tế đã thực hiện.');
            $reference = $data['refund_reference'] ?? null;
            app(CustomerRefundService::class)->assertCompleted($case, $reference);
            app(WalletCheckoutService::class)->refund($order, 'cancel:'.$id);
            $case->update(['refund_status' => 'REFUNDED', 'refund_reference' => $reference, 'refunded_at' => now()]);
            $order->payments()->where('status', 'REFUND_PENDING')->update(['status' => 'REFUNDED']);
            PaymentTransaction::whereHas('payment', fn ($q) => $q->where('order_id', $id))->whereIn('status', ['SUCCESS', 'REFUND_PENDING'])->update(['status' => 'REFUNDED']);
            $this->event($case, 'REFUNDED', $data['note'], $admin->full_name);
            return $case->fresh();
        }, 3);
    }

    public function latePayment(Order $order, PaymentTransaction $transaction): void
    {
        $case = $order->cancellation;
        if (! $case || $case->status !== 'APPROVED' || $case->refund_status === 'REFUNDED') return;
        $case->update(['refund_amount' => $transaction->amount, 'refund_status' => 'PENDING']);
        $this->event($case, 'REFUND_PENDING', 'Nhận thông báo thanh toán sau khi đơn đã hủy; chờ đối soát hoàn tiền, không khôi phục đơn.', 'Hệ thống');
    }

    private function release(Order $order, bool $paid): void
    {
        foreach ($order->items()->orderBy('listing_id')->get() as $item) {
            $listing = Listing::whereKey($item->listing_id)->lockForUpdate()->first();
            if (! $listing) continue;
            Reservation::where('order_id', $order->order_id)->where('listing_id', $item->listing_id)->whereIn('status', ['ACTIVE', 'CONFIRMED'])->update(['status' => 'CANCELLED']);
            $otherHold = Reservation::where('listing_id', $item->listing_id)->active()->exists();
            if (! $otherHold && (($paid && $listing->status === 'SOLD') || ((! $paid || $order->payment_method === 'COD') && $listing->status === 'RESERVED'))) {
                $listing->update(['status' => 'ACTIVE']);
                if ($paid) $listing->deviceUnit?->update(['ownership_status' => 'COMPANY', 'physical_status' => 'AVAILABLE']);
            }
        }
    }
}
