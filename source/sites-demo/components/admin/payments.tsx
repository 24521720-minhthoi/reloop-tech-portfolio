"use client";

import Link from "next/link";
import { FormEvent, useState } from "react";
import { RefreshCw } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { dateTime, Page, shortId, useAdminData } from "@/lib/admin-api";
import { money } from "@/lib/shop-api";
import { AdminFeedback, AdminHeading, AdminLoading, Drawer, EmptyState, Pagination, StatusBadge } from "./ui";
import { TableFilters, useAdminQuery } from "./query";

const statuses: Record<string, string> = {
  APPLIED: "Đã xác nhận thanh toán", REVIEW: "Tiền đến sau hạn / cần đối soát", AMOUNT_MISMATCH: "Sai số tiền",
  ACCOUNT_MISMATCH: "Sai tài khoản", BANK_MISMATCH: "Sai ngân hàng", UNMATCHED: "Chưa tìm được đơn",
  AMBIGUOUS_REFERENCE: "Nhiều mã thanh toán", EXTRA_PAYMENT_REVIEW: "Chuyển thêm tiền",
  DUPLICATE_REFERENCE_REVIEW: "Trùng mã ngân hàng", PENDING_CONFIGURATION: "Thiếu cấu hình", IGNORED_OUTGOING: "Tiền ra — không ghi nhận thu",
};
type BankEvent = { id: number; sepay_id: string; mode: string; status: string; amount: number; expected_amount?: number; account_last_four: string; gateway?: string; reference?: string; transfer_reference?: string; created_at: string; order_id?: string; reviewed_at?: string; reviewer_name?: string; review_note?: string };
type PaymentsData = {
  configuration: { enabled: boolean; ready: boolean; checkout_enabled: boolean; mode: string; key_configured: boolean; bank_name?: string; account_last_four?: string; account_name?: string };
  summary: { received: number; applied: number; needs_review: number; last_received_at?: string };
  events: Page<BankEvent>;
};

export function AdminPayments() {
  const { params, query, set } = useAdminQuery();
  const { data, loading, error, refresh } = useAdminData<PaymentsData>(`/admin/payments/sepay?${query}`);
  const [selected, select] = useState<BankEvent>();
  const [pending, setPending] = useState(false);
  const [actionError, setActionError] = useState<unknown>(null);
  const [success, setSuccess] = useState("");
  async function review(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (pending || !selected) return;
    const note = String(new FormData(event.currentTarget).get("note") || "");
    setPending(true); setActionError(null);
    try {
      await apiRequest(`/admin/payments/sepay/events/${selected.id}/review`, { method: "POST", body: JSON.stringify({ note }) });
      select(undefined); setSuccess("Đã lưu kết quả kiểm tra. Thao tác này không tự chuyển tiền hoặc xác nhận thanh toán."); refresh();
    } catch (error) { setActionError(error); } finally { setPending(false); }
  }
  return <main><AdminHeading title="Thanh toán & đối soát" description="Theo dõi giao dịch SePay, xác nhận tự động và các khoản cần kiểm tra."><button className="btn-secondary" disabled={loading} onClick={refresh}><RefreshCw size={16} />Cập nhật</button></AdminHeading>
    <AdminFeedback error={error} success={success} />
    {data && <>
      <section className="admin-panel"><div className="admin-panel-heading"><h2>SePay {data.configuration.mode === "live" ? "Live · Tiền thật" : "Test · Tiền mô phỏng"}</h2><StatusBadge status={data.configuration.ready ? "ACTIVE" : "PENDING"} label={data.configuration.ready ? "Đã cấu hình nhận webhook" : "Chưa đủ cấu hình"} /></div><div className="admin-panel-body"><p><strong>{data.configuration.bank_name || "Chưa chọn ngân hàng"} · ****{data.configuration.account_last_four || "—"}</strong> · {data.configuration.account_name || "Chưa có tên chủ tài khoản"}</p><p>Nhận webhook: {data.configuration.enabled ? "Đã bật" : "Đã tắt"} · Khóa xác thực: {data.configuration.key_configured ? "Đã cấu hình" : "Chưa có"}</p><p>Thanh toán chuyển khoản: <strong>{data.configuration.checkout_enabled ? "Đang nhận đơn" : "Tạm ngưng tạo QR mới"}</strong></p><p>Thống kê {params.get("mode") === "test" || (!params.get("mode") && data.configuration.mode === "test") ? "Test" : "Live"} · Đã nhận: <strong>{data.summary.received}</strong> · Đã xác nhận: <strong>{data.summary.applied}</strong> · Cần kiểm tra: <strong>{data.summary.needs_review}</strong></p><p>Lần nhận gần nhất ({params.get("mode") || data.configuration.mode}): {dateTime(data.summary.last_received_at)}</p><p>Chỉ đơn khớp mã, tài khoản và đủ số tiền mới được xác nhận tự động. Hoàn tiền cần thực hiện qua ngân hàng và lưu mã giao dịch đối soát.</p></div></section>
      <section className="admin-panel"><TableFilters query={params.get("q") || ""} set={set} placeholder="Mã SePay, mã ngân hàng hoặc mã đơn…"><select aria-label="Môi trường giao dịch" value={params.get("mode") || data.configuration.mode} onChange={event => set({ mode: event.target.value })}><option value="live">Live · Tiền thật</option><option value="test">Test · Mô phỏng</option></select><select aria-label="Trạng thái đối soát" value={params.get("status") || ""} onChange={event => set({ status: event.target.value })}><option value="">Tất cả trạng thái</option>{Object.entries(statuses).map(([code, label]) => <option key={code} value={code}>{label}</option>)}</select><label><input type="checkbox" checked={params.get("needs_review") === "1"} onChange={event => set({ needs_review: event.target.checked ? "1" : "" })} /> Cần kiểm tra</label></TableFilters>
        {loading ? <AdminLoading /> : !data.events.data.length ? <EmptyState title="Chưa có giao dịch phù hợp">Giao dịch sẽ xuất hiện khi SePay gửi webhook về ReLoop. Cấu hình đầy đủ chưa đồng nghĩa đã nhận tiền.</EmptyState> : <div className="admin-table-wrap"><table className="admin-table"><thead><tr><th>Giao dịch / thời gian</th><th>Số tiền</th><th>Đơn hàng</th><th>Kết quả</th><th>Kiểm tra</th></tr></thead><tbody>{data.events.data.map(item => <tr key={item.id}><td><strong>SePay #{item.sepay_id}</strong><small>{dateTime(item.created_at)}</small><small>{item.gateway || "Ngân hàng"} · ****{item.account_last_four}</small><small>{item.reference || "Chưa có mã ngân hàng"}</small></td><td><strong>{money(item.amount)}</strong>{item.expected_amount != null && <small>Đơn hàng: {money(item.expected_amount)}</small>}</td><td>{item.order_id ? <Link className="store-text-link" href={`/admin/orders/${item.order_id}`}>Đơn {shortId(item.order_id)} →</Link> : "Chưa đối chiếu được"}<small className="break-all">{item.transfer_reference || "Chưa xác định mã RL"}</small></td><td><StatusBadge status={item.status === "APPLIED" ? "PAID" : "PENDING"} label={statuses[item.status] || item.status} /></td><td><button className="btn-secondary" onClick={() => { select(item); setActionError(null); }}>Chi tiết</button>{item.reviewed_at && <small>Đã kiểm tra</small>}</td></tr>)}</tbody></table></div>}<Pagination page={data.events} onChange={page => set({ page: String(page) })} /></section>
    </>}
    {!data && loading && <AdminLoading />}
    {selected && <Drawer title={`Đối soát SePay #${selected.sepay_id}`} close={() => { if (!pending) select(undefined); }}><div className="admin-panel-body"><p><strong>{statuses[selected.status] || selected.status}</strong> · {money(selected.amount)}</p><p>Mã ngân hàng: {selected.reference || "Chưa có"}</p><p>Mã thanh toán: <span className="break-all">{selected.transfer_reference || "Không xác định"}</span></p>{selected.order_id && <p><Link className="store-text-link" href={`/admin/orders/${selected.order_id}`}>Mở đơn hàng để xử lý →</Link></p>}
      {selected.reviewed_at ? <><p>Đã kiểm tra bởi {selected.reviewer_name} · {dateTime(selected.reviewed_at)}</p><p>{selected.review_note}</p></> : !["APPLIED", "IGNORED_OUTGOING"].includes(selected.status) ? <form className="admin-form mt-4" onSubmit={review}><AdminFeedback error={actionError} /><p>Kiểm tra sao kê trước khi xử lý. Nếu hoàn tiền, ghi mã giao dịch hoàn thực tế vào ghi chú. Lưu ghi chú không chuyển tiền và không đổi trạng thái thanh toán của đơn.</p><label>Kết quả kiểm tra<textarea name="note" minLength={10} maxLength={1000} required rows={5} /></label><button className="btn-primary" disabled={pending}>{pending ? "Đang lưu…" : "Ghi nhận đã kiểm tra"}</button></form> : <p>Giao dịch này không cần kiểm tra bổ sung.</p>}</div></Drawer>}
  </main>;
}
