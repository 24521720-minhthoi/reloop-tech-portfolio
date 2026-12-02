"use client";
import { FormEvent, useState } from "react";
import { apiRequest } from "@/lib/api-client";
import { AdminOrder } from "@/lib/admin-api";
import { ShopNotice } from "@/components/shop-notice";
import { money } from "@/lib/shop-api";

export function AdminCheckoutInfo({ order, changed }: { order: AdminOrder; changed: () => void }) {
  const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null);
  const address = order.shipping_address;
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (pending) return;
    const values = Object.fromEntries(new FormData(event.currentTarget));
    setPending(true); setError(null);
    try { await apiRequest(`/admin/orders/${order.order_id}/bank-payment`, { method: "POST", body: JSON.stringify({ ...values, amount: Number(values.amount) }) }); changed(); }
    catch (error) { setError(error); } finally { setPending(false); }
  }
  return <section className="admin-panel"><div className="admin-panel-heading"><h2>Thông tin khách đã đặt</h2></div><div className="admin-panel-body"><ShopNotice error={error} returnTo={`/admin/orders/${order.order_id}`} />
    {address ? <dl className="admin-facts"><div><dt>Người nhận</dt><dd>{address.name} · {address.phone}</dd></div><div><dt>Địa chỉ</dt><dd>{address.address}, {address.ward}, {address.province}</dd></div><div><dt>Email nhận đơn</dt><dd>{order.contact_email}</dd></div><div><dt>Vận chuyển</dt><dd>{order.shipping_method === "CARRIER" ? "Hãng vận chuyển · Thử nghiệm" : order.shipping_method === "EXPRESS" ? "Ưu tiên" : "Tiêu chuẩn"} · {money(order.shipping_fee || 0)}</dd></div><div><dt>Ghi chú khách</dt><dd>{order.customer_note || "Không có"}</dd></div></dl> : <p className="admin-muted">Đơn tạo từ phiên bản cũ chưa ghi nhận địa chỉ tại checkout.</p>}
    <p className="mt-4 font-semibold">Thanh toán: {order.payment_method === "WALLET" ? "Ví ReLoop" : order.payment_method === "COD" ? "Thu tiền khi nhận hàng (COD)" : order.payment_method === "BANKING" ? "Chuyển khoản ngân hàng" : order.payment_method === "SANDBOX" ? "Thử nghiệm — không phải tiền thật" : "Đơn cũ"}</p>
    {Number(order.wallet_applied||0)>0 && <p>Đã dùng Ví ReLoop: <strong>{money(order.wallet_applied||0)}</strong>. Tổng thanh toán còn lại không bao gồm phần đã trừ ví.</p>}
    {order.payment_method === "BANKING" && ["PENDING_PAYMENT", "EXPIRED", "CANCELLED"].includes(order.status) && <form onSubmit={submit} className="admin-form mt-4"><p className="admin-form-intro">Chỉ xác nhận khi đã kiểm tra giao dịch có trên tài khoản ngân hàng của cửa hàng. Ảnh chuyển khoản từ khách không thay thế đối soát.{order.status !== "PENDING_PAYMENT" && " Đơn đã hủy/hết hạn: tiền đến muộn chỉ được ghi nhận chờ hoàn, không khôi phục đơn hoặc lấy lại máy đã mở bán."}</p><label>Mã giao dịch ngân hàng<input name="bank_reference" required minLength={5} maxLength={120} /></label><label>Số tiền thực nhận<input name="amount" type="number" required min={1} defaultValue={Number(order.total_amount)} /></label><label><input type="checkbox" name="confirmed" value="1" required /> Tôi đã đối soát đúng số tiền và nội dung chuyển khoản</label><button disabled={pending} className="btn-primary">{pending ? "Đang đối soát…" : "Xác nhận đã nhận chuyển khoản"}</button></form>}
  </div></section>;
}
