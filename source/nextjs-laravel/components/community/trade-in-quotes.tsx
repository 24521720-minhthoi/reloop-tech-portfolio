"use client";

import { FormEvent, useCallback, useEffect, useRef, useState } from "react";
import { Check, RefreshCw, RotateCcw } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { money } from "@/lib/shop-api";
import { TradeIn, TradeInOffer, TradeInQuoteRoom } from "@/lib/trade-in-types";
import { usePrivateRealtime } from "@/lib/realtime";
import { ShopNotice } from "../shop-notice";

const quoteStates: Record<string, string> = { PENDING: "Chờ xác nhận", ACCEPTED: "Đã đồng ý bán", REJECTED: "Đã chọn nhận lại máy", EXPIRED: "Hết hạn phản hồi", SUPERSEDED: "Đã được thay thế" };
const quoteDate = (value: string) => value ? new Date(value).toLocaleString("vi-VN") : "";

export function QuoteHistory({ quotes }: { quotes: TradeInOffer[] }) {
  if (!quotes.length) return null;
  return <details className="quote-history"><summary>Lịch sử báo giá ({quotes.length} phiên bản)</summary><ol>{quotes.map((quote, index) => <li key={quote.valuation_id}>
    <div className="quote-history-heading"><strong>Phiên bản {quote.revision_number || 1} · {money(quote.final_price)}</strong><span>{index === 0 ? "Mới nhất · " : ""}{quoteStates[quote.status] || quote.status}</span></div>
    <p>{quote.revision_reason || "Báo giá sau kiểm định."}</p><small>{quote.issuer_name || "ReLoop"}{quote.created_at ? ` · ${quoteDate(quote.created_at)}` : ""}</small>
  </li>)}</ol></details>;
}

function OpenQuoteChat({ requestId }: { requestId: string }) {
  return <a className="store-text-link" href={`#inspection-chat-${requestId}`} onClick={() => {
    const toggle = document.getElementById(`inspection-chat-${requestId}`)?.querySelector<HTMLButtonElement>(".inspection-chat-toggle");
    if (toggle?.getAttribute("aria-expanded") === "false") toggle.click();
  }}>Trao đổi về kết quả kiểm định & báo giá →</a>;
}

export function CustomerQuote({ trade, changed }: { trade: TradeIn; changed: () => Promise<unknown> }) {
  const quote = trade.final_offer;
  const [choice, setChoice] = useState<{ decision: "ACCEPT" | "REJECT"; quoteId: string }>();
  const [reason, setReason] = useState("Mức giá chưa phù hợp");
  const [contact, setContact] = useState({ name: trade.pickup_contact_name || "", phone: trade.pickup_contact_phone || "", address: trade.pickup_address || "" });
  const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null); const [notice, setNotice] = useState("");
  const busy = useRef(false); const seenQuote = useRef(quote?.valuation_id);
  useEffect(() => {
    if (seenQuote.current && seenQuote.current !== quote?.valuation_id) { setChoice(undefined); setNotice("ReLoop vừa điều chỉnh báo giá. Hãy xem giá và lý do mới trước khi xác nhận."); }
    seenQuote.current = quote?.valuation_id;
  }, [quote?.valuation_id]);
  if (!quote) return null;
  const canRespond = quote.status === "PENDING" && Date.parse(quote.expired_at) > Date.now() && !["ACCEPTED", "PAID_OUT", "COMPLETED", "REJECTED", "CANCELLED"].includes(trade.status);
  async function respond(event: FormEvent) {
    event.preventDefault(); if (busy.current || !choice || !quote) return;
    if (choice.quoteId !== quote.valuation_id) { setChoice(undefined); setError(Error("Báo giá đã thay đổi. Vui lòng xem và xác nhận phiên bản mới.")); return; }
    busy.current = true; setPending(true); setError(null);
    try {
      await apiRequest(`/v1/trade-in/${trade.request_id}/respond`, { method: "POST", body: JSON.stringify({ decision: choice.decision, valuation_id: choice.quoteId,
        ...(choice.decision === "REJECT" ? { rejection_reason: reason, return_address: contact.address, return_contact_name: contact.name, return_contact_phone: contact.phone } : {}) }) });
      setChoice(undefined); setNotice(choice.decision === "ACCEPT" ? "Đã ghi nhận xác nhận của bạn và chuyển sang đối soát chi trả." : "Đã ghi nhận yêu cầu nhận lại máy."); await changed();
    } catch (error) { setError(error); await changed(); } finally { busy.current = false; setPending(false); }
  }
  return <section id={`trade-in-quote-${trade.request_id}`} className="trade-in-quote quote-customer" aria-label="Báo giá thu mua chính thức">
    <p className="eyebrow">KẾT QUẢ SAU KIỂM ĐỊNH</p><h2>Báo giá chính thức của bạn</h2>
    <div className="quote-version-row"><span className="admin-badge">Phiên bản {quote.revision_number || 1}</span><span>{quoteStates[quote.status] || quote.status}</span></div>
    {notice && <p className="quote-notice" role="status">{notice}</p>}<ShopNotice error={error} returnTo={`/trade-in/requests/${trade.request_id}`} />
    <p className="quote-current-price">{money(quote.final_price)}</p>
    {!!quote.previous_valuation_id && <p className="quote-revision-reason"><strong>Lý do điều chỉnh:</strong> {quote.revision_reason}</p>}
    <p className="quote-meta">{quote.issuer_name ? `Người phát hành: ${quote.issuer_name} · ` : ""}Hạn phản hồi: {quoteDate(quote.expired_at)}</p>
    {canRespond ? <>
      <p className="quote-explanation">Xem kết quả kiểm định và lịch sử giá. Chỉ thao tác xác nhận bán dưới đây mới tạo yêu cầu chi trả; tin nhắn trong chat dùng để trao đổi và giải thích.</p>
      {!choice ? <div className="quote-actions"><button className="btn-primary" onClick={() => setChoice({ decision: "ACCEPT", quoteId: quote.valuation_id })}><Check size={16} />Đồng ý bán với giá {money(quote.final_price)}</button><button className="btn-secondary" onClick={() => setChoice({ decision: "REJECT", quoteId: quote.valuation_id })}><RotateCcw size={15} />Từ chối & nhận lại máy</button></div> : <form className="support-form quote-decision-form" onSubmit={respond}>
        <h3>{choice.decision === "ACCEPT" ? "Xác nhận bán thiết bị" : "Xác nhận yêu cầu trả lại máy"}</h3>
        {choice.decision === "ACCEPT" ? <p>Bạn xác nhận báo giá phiên bản {quote.revision_number || 1}, số tiền <strong>{money(quote.final_price)}</strong>. Sau khi chốt, hồ sơ chuyển sang đối soát chi trả và khóa điều chỉnh giá.</p> : <>
          <label>Lý do không bán<textarea value={reason} onChange={e => setReason(e.target.value)} maxLength={255} required /></label>
          <label>Người nhận lại máy<input maxLength={100} value={contact.name} onChange={e => setContact({ ...contact, name: e.target.value })} required /></label>
          <label>Số điện thoại<input type="tel" maxLength={30} value={contact.phone} onChange={e => setContact({ ...contact, phone: e.target.value })} required /></label>
          <label>Địa chỉ nhận lại thiết bị<textarea value={contact.address} maxLength={500} onChange={e => setContact({ ...contact, address: e.target.value })} required /></label>
          <p>ReLoop sẽ tạo hồ sơ chuyển hoàn theo thông tin bạn xác nhận.</p>
        </>}
        <div className="quote-actions"><button disabled={pending || choice.quoteId !== quote.valuation_id} className="btn-primary">{pending ? "Đang ghi nhận…" : choice.decision === "ACCEPT" ? "Xác nhận bán" : "Xác nhận nhận lại máy"}</button><button type="button" disabled={pending} className="btn-secondary" onClick={() => setChoice(undefined)}>Quay lại</button></div>
      </form>}
    </> : <p className="quote-explanation">{quote.status === "ACCEPTED" ? trade.status === "PAID_OUT" ? "Đã đối soát chi trả theo báo giá bạn xác nhận." : "Bạn đã đồng ý bán. Hồ sơ đang được đối soát để chi trả." : quote.status === "REJECTED" ? "Bạn đã chọn nhận lại thiết bị. Theo dõi thông tin chuyển hoàn bên dưới." : "Báo giá đã hết hạn phản hồi. Hãy liên hệ bộ phận thu mua để được xem xét lại; hệ thống không tự chấp nhận bán."}</p>}
    <OpenQuoteChat requestId={trade.request_id} /><QuoteHistory quotes={trade.quote_history || [quote]} />
  </section>;
}

export function TradeInQuoteManager({ requestId, changed }: { requestId: string; changed: () => unknown }) {
  const [room, setRoom] = useState<TradeInQuoteRoom>(); const [error, setError] = useState<unknown>(null); const [success, setSuccess] = useState("");
  const [baseId, setBaseId] = useState(""); const [price, setPrice] = useState(""); const [reason, setReason] = useState(""); const [hours, setHours] = useState("48"); const [confirmed, setConfirmed] = useState(false); const [pending, setPending] = useState(false); const busy = useRef(false);
  const load = useCallback(async () => { try { setRoom(await apiRequest<TradeInQuoteRoom>(`/trade-in-quotes/${requestId}`)); } catch (error) { setError(error); } }, [requestId]);
  useEffect(() => { load(); }, [load]);
  usePrivateRealtime(room ? `trade-in-order.${requestId}` : undefined, "TradeInQuoteUpdated", load);
  const current = room?.current; const stale = !!baseId && baseId !== current?.valuation_id;
  useEffect(() => { setConfirmed(false); }, [current?.valuation_id]);
  function start() { if (!current) return; setBaseId(current.valuation_id); setPrice(String(current.final_price)); setReason(""); setHours("48"); setConfirmed(false); setSuccess(""); setError(null); }
  async function submit(event: FormEvent) {
    event.preventDefault(); if (busy.current || !room?.can_revise || stale || !confirmed) return;
    busy.current = true; setPending(true); setError(null);
    try { await apiRequest(`/admin/trade-in/${requestId}/quotes`, { method: "POST", body: JSON.stringify({ expected_valuation_id: baseId, final_price: Number(price), reason, valid_hours: Number(hours), confirmed }) }); setBaseId(""); setSuccess("Đã phát hành báo giá mới. Khách cần xem và xác nhận lại trước khi chi trả."); await load(); await changed(); }
    catch (error) { setError(error); await load(); } finally { busy.current = false; setPending(false); }
  }
  return <section className="admin-panel trade-in-quote-manager" aria-label="Quản lý báo giá thu mua"><div className="admin-panel-heading"><h2>Báo giá & lịch sử điều chỉnh</h2><button aria-label="Cập nhật báo giá" disabled={pending} onClick={load}><RefreshCw size={16} /></button></div><div className="admin-panel-body">
    <ShopNotice error={error} returnTo="/operations/trade-in" />{success && <p className="quote-notice" role="status">{success}</p>}
    {!room && !error && <p role="status">Đang tải báo giá…</p>}
    {current && <><div className="quote-version-row"><span className="admin-badge">Phiên bản {current.revision_number}</span><span>{quoteStates[current.status] || current.status}</span></div><p className="quote-current-price">{money(current.final_price)}</p><p className="quote-meta">{current.issuer_name} · Hạn phản hồi: {quoteDate(current.expired_at)}</p><p className="quote-revision-reason">{current.revision_reason}</p></>}
    {room && !current && <p className="admin-muted">Chưa phát hành báo giá sau kiểm định.</p>}
    {room && <p className="quote-explanation">{room.is_admin ? room.revision_hint : "Kỹ thuật viên giải thích kết quả và bổ sung bằng chứng qua chat. Quản trị viên phụ trách điều chỉnh báo giá chính thức."}</p>}
    {room?.can_revise && !baseId && <button className="btn-secondary" onClick={start}>Điều chỉnh & phát hành báo giá mới</button>}
    {baseId && room?.can_revise && <form className="support-form quote-revision-form" onSubmit={submit} aria-label="Điều chỉnh báo giá">
      <h3>Phát hành báo giá mới</h3><p>Giá và lý do sẽ hiển thị cho khách, được lưu vào lịch sử và thông báo trong chat.</p>
      {stale && <div className="quote-notice" role="alert">Báo giá đã thay đổi trong lúc bạn nhập. Hãy xem phiên bản mới nhất trước khi tiếp tục.<button type="button" className="store-text-link" onClick={start}>Sử dụng báo giá mới nhất</button></div>}
      <label>Giá thu mua mới (VNĐ)<input name="final_price" type="number" min={1} max={999999999999} step={1} value={price} onChange={e => setPrice(e.target.value)} required disabled={pending} /></label>
      <label>Lý do điều chỉnh gửi khách<textarea name="reason" minLength={10} maxLength={2000} value={reason} onChange={e => setReason(e.target.value)} required disabled={pending} /></label>
      <label>Thời hạn phản hồi<select name="valid_hours" value={hours} onChange={e => setHours(e.target.value)} disabled={pending}><option value="24">24 giờ</option><option value="48">48 giờ</option><option value="72">72 giờ</option><option value="168">7 ngày</option></select></label>
      <label className="support-checkbox"><input type="checkbox" checked={confirmed} onChange={e => setConfirmed(e.target.checked)} required disabled={pending || stale} />Tôi xác nhận thay báo giá hiện tại bằng mức {money(Number(price))}. Khách phải đồng ý lại trước khi chi trả.</label>
      <div className="quote-actions"><button className="btn-primary" disabled={pending || stale || !confirmed || (Number(price) === Number(current?.final_price) && current?.status !== "EXPIRED")}>{pending ? "Đang phát hành…" : "Phát hành báo giá mới"}</button><button type="button" className="btn-secondary" onClick={() => setBaseId("")} disabled={pending}>Hủy chỉnh sửa</button></div>
    </form>}
    {room && <QuoteHistory quotes={room.history} />}
  </div></section>;
}
