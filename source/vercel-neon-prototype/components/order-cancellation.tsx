"use client";
import { FormEvent, useRef, useState } from "react";
import { apiRequest } from "@/lib/api-client";
import { money } from "@/lib/shop-api";
import { cancellationReasons, cancellationStatuses, OrderCancellation } from "@/lib/order-cancellations";
import { CustomerRefundPanel } from "./customer-refund";
import { ShopNotice } from "./shop-notice";

export function CancellationSummary({ data }: { data: OrderCancellation }) {
  return <div className="order-cancellation-summary"><strong>{cancellationStatuses[data.status] || data.status}</strong>
    <p>Lý do: {cancellationReasons[data.reason] || data.reason}{data.note ? ` · ${data.note}` : ""}</p>
    {data.status === "REQUESTED" && <p>{data.mode === "CARRIER_REVIEW" ? "ReLoop cần xác minh khả năng dừng giao với đơn vị vận chuyển. Gửi yêu cầu chưa đồng nghĩa đơn đã hủy." : "Chờ ReLoop xác minh trước khi hủy. Đơn chưa được hủy cho đến khi yêu cầu được chấp thuận."}</p>}
    {data.review_note && <p>Phản hồi: {data.review_note}</p>}
    {data.return_status === "RETURNING" && <p>Đang chờ vận chuyển hoàn về kho. Chưa hoàn tất nhận hàng và đối soát hoàn tiền.</p>}
    {data.return_status === "RECEIVED" && <p>Kho đã xác minh nhận lại thiết bị · {data.receipt_reference}</p>}
    {data.refund_status === "PENDING" && <p><strong>Chờ đối soát hoàn tiền: {money(data.refund_amount)}</strong></p>}
    {data.refund_status === "REFUNDED" && <p>Đã đối soát hoàn {money(data.refund_amount)} · Mã giao dịch: {data.refund_reference}</p>}
    {!!data.events?.length && <details><summary>Lịch sử xử lý hủy đơn</summary><ol>{data.events.map((event, index) => <li key={index}><strong>{cancellationStatuses[event.status] || event.status}</strong><p>{event.note}</p><small>{event.actor} · {new Date(event.at).toLocaleString("vi-VN")}</small></li>)}</ol></details>}
  </div>;
}

export function CustomerOrderCancellation({ orderId, mode, data, changed }: { orderId: string; mode?: string | null; data?: OrderCancellation | null; changed: () => Promise<unknown> }) {
  const [open, setOpen] = useState(false); const [reason, setReason] = useState("CHANGE_MIND"); const [note, setNote] = useState(""); const [confirmed, setConfirmed] = useState(false);
  const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null); const busy = useRef(false);
  async function submit(event: FormEvent) {
    event.preventDefault(); if (busy.current || !confirmed) return;
    busy.current = true; setPending(true); setError(null);
    try { await apiRequest(`/buyer/orders/${orderId}/cancel`, { method: "POST", body: JSON.stringify({ reason, note: note || null, confirmed }) }); setOpen(false); await changed(); }
    catch (error) { setError(error); await changed(); } finally { busy.current = false; setPending(false); }
  }
  return <section className="order-cancellation" aria-label="Hủy đơn hàng"><ShopNotice error={error} returnTo="/orders" />
    {data ? <><CancellationSummary data={data} />{["PENDING","REFUNDED"].includes(data.refund_status)&&data.return_status!=="RETURNING"&&<CustomerRefundPanel kind="cancellation" id={orderId} changed={changed}/>}</> : mode && <>{!open ? <button className="btn-secondary" onClick={() => { setOpen(true); setConfirmed(false); }}>{mode === "IMMEDIATE" ? "Hủy đơn hàng" : "Yêu cầu hủy đơn"}</button> : <form className="support-form order-cancel-form" onSubmit={submit} aria-label="Xác nhận hủy đơn">
      <h3>{mode === "IMMEDIATE" ? "Xác nhận hủy đơn chưa thanh toán" : "Gửi yêu cầu hủy đơn"}</h3>
      <p>{mode === "IMMEDIATE" ? "Hủy toàn bộ đơn và giải phóng thiết bị đang giữ cho đơn này. Bạn có thể đặt đơn mới nếu còn hàng." : mode === "CARRIER_REVIEW" ? "Đơn đã bàn giao vận chuyển. ReLoop sẽ xác minh với đơn vị giao hàng; yêu cầu có thể bị từ chối nếu không dừng giao được." : "Đơn đã thanh toán. ReLoop cần xét duyệt trước khi hủy và xử lý hoàn tiền; gửi yêu cầu chưa phải hủy thành công."}</p>
      <label>Lý do hủy<select value={reason} onChange={event => setReason(event.target.value)} disabled={pending}>{Object.entries(cancellationReasons).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
      <label>Ghi chú {reason === "OTHER" ? "(bắt buộc)" : "(không bắt buộc)"}<textarea value={note} onChange={event => setNote(event.target.value)} minLength={5} maxLength={1000} required={reason === "OTHER"} disabled={pending} /></label>
      <label className="support-checkbox"><input type="checkbox" checked={confirmed} onChange={event => setConfirmed(event.target.checked)} required disabled={pending} />Tôi xác nhận hủy toàn bộ đơn. Mỗi đơn chỉ có một yêu cầu hủy; sau khi bị từ chối không gửi lại yêu cầu hủy.</label>
      <div className="quote-actions"><button className="btn-primary" disabled={pending || !confirmed}>{pending ? "Đang xử lý…" : mode === "IMMEDIATE" ? "Xác nhận hủy đơn" : "Gửi yêu cầu hủy"}</button><button className="btn-secondary" type="button" disabled={pending} onClick={() => setOpen(false)}>Giữ lại đơn hàng</button></div>
    </form>}</>}
  </section>;
}

export function AdminOrderCancellation({ orderId, data, changed }: { orderId: string; data?: OrderCancellation | null; changed: () => unknown }) {
  const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null); const busy = useRef(false);
  if (!data) return null;
  async function submit(event: FormEvent<HTMLFormElement>, action: string) {
    event.preventDefault(); if (busy.current) return; busy.current = true; setPending(true); setError(null);
    const form = event.currentTarget; const body: Record<string, unknown> = Object.fromEntries(new FormData(form));
    if (body.carrier_confirmed) body.carrier_confirmed = true;
    try { await apiRequest(`/admin/orders/${orderId}/cancellation/${action}`, { method: "POST", body: JSON.stringify(body) }); form.reset(); await changed(); }
    catch (error) { setError(error); await changed(); } finally { busy.current = false; setPending(false); }
  }
  return <section className="admin-panel" aria-label="Xử lý hủy đơn"><div className="admin-panel-heading"><h2>Yêu cầu hủy đơn hàng</h2></div><div className="admin-panel-body"><ShopNotice error={error} returnTo={`/admin/orders/${orderId}`} /><CancellationSummary data={data} />
    {data.status === "REQUESTED" && <form className="admin-form order-cancel-review" onSubmit={event => submit(event, "review")}><label>Kết quả xử lý<select name="decision"><option value="APPROVE">Chấp thuận hủy</option><option value="REJECT">Từ chối yêu cầu hủy</option></select></label>
      <label>Phản hồi cho khách<textarea name="note" required minLength={5} maxLength={2000} /></label>
      {data.mode === "CARRIER_REVIEW" && <><p className="admin-muted">Khi chấp thuận, cần có xác nhận dừng giao thực tế. Hàng đang vận chuyển không được đưa lại lên cửa hàng trước khi kho nhận và kiểm tra.</p><label>Mã tham chiếu phản hồi nhà vận chuyển<input name="carrier_reference" minLength={3} maxLength={255} /></label><label className="support-checkbox"><input type="checkbox" name="carrier_confirmed" value="1" />Đã xác minh nhà vận chuyển chấp nhận dừng giao và vận chuyển hoàn.</label></>}
      <button className="btn-primary" disabled={pending}>{pending ? "Đang lưu…" : "Lưu kết quả hủy đơn"}</button></form>}
    {data.status === "APPROVED" && data.return_status === "RETURNING" && <form className="admin-form order-cancel-received" onSubmit={event => submit(event, "received")}><h3>Nhận lại thiết bị tại kho</h3><label>Mã biên nhận kho<input name="receipt_reference" required minLength={3} maxLength={255} /></label><label>Kết quả kiểm tra<textarea name="note" required minLength={5} maxLength={2000} /></label><label className="support-checkbox"><input type="checkbox" name="confirmed" value="1" required />Đã nhận đủ hàng, đối chiếu serial và kiểm tra thiết bị đủ điều kiện nhập lại tồn kho.</label><button className="btn-primary" disabled={pending}>{pending ? "Đang lưu…" : "Xác nhận nhận lại hàng hủy"}</button></form>}
    {data.status === "APPROVED" && ["PENDING","REFUNDED"].includes(data.refund_status) && data.return_status !== "RETURNING" && <CustomerRefundPanel kind="cancellation" id={orderId} admin changed={changed} />}
  </div></section>;
}
