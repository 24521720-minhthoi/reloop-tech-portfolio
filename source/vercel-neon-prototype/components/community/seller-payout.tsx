"use client";

import Link from "next/link";
import { FormEvent, useCallback, useEffect, useState } from "react";
import { Landmark, RefreshCw } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { money } from "@/lib/shop-api";
import { usePrivateRealtime } from "@/lib/realtime";
import { ShopNotice } from "../shop-notice";

type Bank = { bin: string; name: string; full_name: string };
type Recipient = { bank_bin: string; bank_name: string; account_number: string; account_name: string };
type SellerPayoutData = {
  details: Recipient | null; details_version: number; can_edit: boolean;
  payout: { payout_id: string; amount: string | number; status: string; payment_reference?: string; paid_at?: string; email_status: string } | null;
  events: { action: string; note: string; created_at: string }[]; mail_preview_url?: string;
};

export function SellerPayout({ requestId }: { requestId: string }) {
  const [data, setData] = useState<SellerPayoutData>(); const [banks, setBanks] = useState<Bank[]>([]);
  const [input, setInput] = useState({ bank_bin: "", account_number: "", account_name: "" });
  const [editing, setEditing] = useState(false); const [pending, setPending] = useState(false);
  const [editVersion, setEditVersion] = useState(0);
  const [error, setError] = useState<unknown>(null); const [notice, setNotice] = useState("");
  const load = useCallback(async () => {
    try { const value = await apiRequest<SellerPayoutData>(`/buyer/trade-in/${requestId}/payout`); setData(value); setError(null); }
    catch (error) { setError(error); }
  }, [requestId]);
  useEffect(() => { load(); apiRequest<Bank[]>("/buyer/payout-banks").then(setBanks).catch(setError); }, [load]);
  useEffect(() => {
    window.addEventListener("focus", load);
    const timer = setInterval(() => { if (document.visibilityState === "visible") load(); }, 10000);
    return () => { window.removeEventListener("focus", load); clearInterval(timer); };
  }, [load]);
  usePrivateRealtime(`trade-in-order.${requestId}`, "TradeInQuoteUpdated", load);
  function edit() { setInput(data?.details ? { bank_bin: data.details.bank_bin, account_number: data.details.account_number, account_name: data.details.account_name } : { bank_bin: "", account_number: "", account_name: "" }); setEditVersion(data?.details_version || 0); setEditing(true); setNotice(""); }
  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); if (pending || !data) return;
    setPending(true); setError(null);
    try {
      setData(await apiRequest<SellerPayoutData>(`/buyer/trade-in/${requestId}/payout-details`, { method: "PUT", body: JSON.stringify({ ...input, expected_version: editVersion, confirmed: true }) }));
      setEditing(false); setNotice("Đã lưu tài khoản nhận tiền bạn xác nhận.");
    } catch (error) { setError(error); } finally { setPending(false); }
  }
  const payout = data?.payout;
  return <section id={`seller-payout-${requestId}`} className="checkout-panel seller-payout"><h2><Landmark size={22} />Nhận tiền bán thiết bị</h2>
    <p>ReLoop chuyển khoản tới ngân hàng Việt Nam sau khi bạn chấp nhận báo giá chính thức. Bạn không cần chuyển phí để nhận tiền thu mua.</p>
    <ShopNotice error={error} returnTo={`/trade-in/requests/${requestId}`} />{notice && <p className="admin-success" role="status">{notice}</p>}
    {!data && !error && <p role="status">Đang tải thông tin nhận tiền…</p>}
    {data && <>
      {payout && <div className="seller-payout-status"><strong>{payout.status === "PAID_OUT" ? "Đã đối soát chi trả" : payout.status === "PROCESSING" ? "ReLoop đang thực hiện chuyển khoản" : data.details ? "Đã chấp nhận giá · Chờ chi trả" : "Cần bổ sung tài khoản nhận tiền"}</strong><b>{money(payout.amount)}</b>{payout.status === "PAID_OUT" ? <><p>Mã giao dịch: {payout.payment_reference}</p><p>{payout.paid_at && new Date(payout.paid_at).toLocaleString("vi-VN")}</p></> : <p>Chưa có xác nhận chuyển tiền thành công. Thông tin nhận tiền được khóa khi nhân viên bắt đầu chi trả.</p>}</div>}
      {data.details && !editing && <><dl className="payment-bank"><div><dt>Ngân hàng nhận</dt><dd>{data.details.bank_name}</dd></div><div><dt>Số tài khoản</dt><dd>{data.details.account_number}</dd></div><div><dt>Chủ tài khoản</dt><dd>{data.details.account_name}</dd></div></dl><p className="checkout-help">Thông tin do bạn cung cấp. ReLoop kiểm tra người thụ hưởng trên ứng dụng ngân hàng trước khi chuyển.</p></>}
      {data.can_edit && !editing && <button type="button" className="btn-secondary mt-4" onClick={edit}>{data.details ? "Thay đổi tài khoản nhận tiền" : "Thêm tài khoản nhận tiền"}</button>}
      {data.can_edit && editing && <form className="support-form seller-payout-form" onSubmit={save}>
        {editVersion !== data.details_version && <p role="alert">Thông tin đã thay đổi ở một phiên khác. <button type="button" className="checkout-text-button" onClick={edit}>Tải thông tin mới trước khi sửa</button></p>}
        <label>Ngân hàng<select name="payout_bank_bin" value={input.bank_bin} onChange={event => setInput({ ...input, bank_bin: event.target.value })} required><option value="">Chọn ngân hàng nhận tiền</option>{banks.map(bank => <option key={bank.bin} value={bank.bin}>{bank.name} · {bank.full_name}</option>)}</select></label>
        <label>Số tài khoản nhận tiền<input name="payout_account_number" inputMode="numeric" autoComplete="off" pattern="[0-9]{6,19}" maxLength={19} required value={input.account_number} onChange={event => setInput({ ...input, account_number: event.target.value.replace(/\D/g, "") })} /></label>
        <label>Tên chủ tài khoản theo ngân hàng<input name="payout_account_name" minLength={3} maxLength={100} autoComplete="off" required placeholder="NGUYEN VAN A" value={input.account_name} onChange={event => setInput({ ...input, account_name: event.target.value.toUpperCase() })} /></label>
        <label className="support-checkbox"><input type="checkbox" name="payout_recipient_confirmed" required />Tôi xác nhận thông tin đúng và mình là chủ tài khoản hoặc được phép nhận tiền qua tài khoản này.</label>
        <p className="checkout-help">Không nhập số thẻ, mật khẩu ngân hàng hoặc OTP. Số tài khoản khác với số in trên thẻ.</p><div className="checkout-action-row"><button className="btn-primary" disabled={pending || editVersion !== data.details_version}>{pending ? "Đang lưu…" : "Lưu tài khoản nhận tiền"}</button><button type="button" className="btn-secondary" disabled={pending} onClick={() => setEditing(false)}>Hủy chỉnh sửa</button></div>
      </form>}
      {!data.can_edit && payout?.status === "PROCESSING" && <p className="checkout-help">Khoản chi đã khóa người nhận. Nếu thông tin sai, liên hệ hỗ trợ ngay; không tự thay đổi tài khoản khi đang chuyển tiền.</p>}
      {data.events.length > 0 && <details className="mt-5"><summary>Lịch sử nhận tiền ({data.events.length})</summary><ol className="seller-payout-events">{data.events.map((event,index) => <li key={index}><p>{event.note}</p><small>{new Date(event.created_at).toLocaleString("vi-VN")}</small></li>)}</ol></details>}
      {data.mail_preview_url && <p className="checkout-help mt-4">Email thông báo đang được kiểm thử tại <a href={data.mail_preview_url} target="_blank" rel="noreferrer">hộp thư local</a>, chưa gửi ra Gmail thật.</p>}
      <div className="checkout-action-row mt-4"><button type="button" className="checkout-text-button" disabled={pending} onClick={load}><RefreshCw size={15} />Cập nhật chi trả</button><Link className="checkout-text-button" href={`/support/cases/new?kind=C2B&request=${requestId}`}>Hỗ trợ khoản chi →</Link></div>
    </>}
  </section>;
}
