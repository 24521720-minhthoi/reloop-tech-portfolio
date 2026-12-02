export type OrderCancellation = {
  cancellation_id: string; order_id: string; mode: string; status: string; reason: string; note?: string; review_note?: string;
  carrier_reference?: string; return_status: string; receipt_reference?: string; refund_amount: string | number;
  refund_status: string; refund_reference?: string; created_at: string; reviewed_at?: string; refunded_at?: string;
  events: { status: string; note: string; actor: string; at: string }[];
};
export const cancellationReasons: Record<string, string> = { WRONG_ITEM: "Đặt nhầm sản phẩm", CHANGE_DETAILS: "Muốn thay đổi thông tin đơn hàng", CHANGE_MIND: "Không còn nhu cầu mua", PAYMENT_ISSUE: "Muốn thay đổi cách thanh toán", OTHER: "Lý do khác" };
export const cancellationStatuses: Record<string, string> = { REQUESTED: "Đang chờ xử lý yêu cầu hủy", APPROVED: "Đã chấp thuận hủy đơn", REJECTED: "Yêu cầu hủy bị từ chối", RECEIVED: "Đã kiểm tra và nhận lại tại kho", REFUND_PENDING: "Chờ đối soát hoàn tiền", REFUNDED: "Đã đối soát hoàn tiền" };
