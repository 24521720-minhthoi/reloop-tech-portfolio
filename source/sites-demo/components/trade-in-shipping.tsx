"use client";

import { FormEvent, useCallback, useEffect, useRef, useState } from "react";
import { RefreshCw, Truck } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { CarrierConnection, ShippingAddress, ShippingQuote, money } from "@/lib/shop-api";
import { GhnAddressFields } from "./ghn-address-fields";
import { ShopNotice } from "./shop-notice";

type Shipment = { id: string; direction: "INBOUND" | "RETURN"; attempt: number; carrier_code?: string; partner_reference: string; status: string; status_label: string; quoted_fee: number; actual_fee?: number; cod_amount: number; operation?: string; last_error?: string; webhook_received_at?: string; events: { id: number; status_label: string; note: string; applied: boolean; occurred_at: string }[] };
type Room = { request_id: string; version: number; pickup_address?: ShippingAddress; return_address?: ShippingAddress; delivery_method: string; status: string; return_required: boolean; can_edit_inbound: boolean; can_edit_return: boolean; connection: CarrierConnection; fee_policy: string; shipments: Shipment[] };
const emptyAddress: ShippingAddress = { name: "", phone: "", province: "", ward: "", address: "" };

export function TradeInShipping({ requestId, staff = false, changed }: { requestId: string; staff?: boolean; changed?: () => unknown }) {
  const [room, setRoom] = useState<Room>(); const [error, setError] = useState<unknown>(); const [admin, setAdmin] = useState(false); const lastStatus = useRef(""); const changedRef = useRef(changed); changedRef.current = changed;
  const load = useCallback(async () => {
    try { const value = await apiRequest<Room>(`/trade-in-shipping/${requestId}`); setRoom(value); setError(null);
      if (lastStatus.current && lastStatus.current !== value.status) changedRef.current?.(); lastStatus.current = value.status;
    } catch (error) { setError(error); }
  }, [requestId]);
  useEffect(() => { try { setAdmin(JSON.parse(localStorage.getItem("reloop_user") || "{}").roles?.includes("ADMIN")); } catch {} void load(); const timer = setInterval(() => { if (!document.hidden) void load(); }, 15000); window.addEventListener("focus", load); return () => { clearInterval(timer); window.removeEventListener("focus", load); }; }, [load]);
  if (room && room.connection.mode !== "ghn_staging" && !room.shipments.length) return null;
  return <section className="checkout-panel c2b-shipping" aria-label="Giao nhận thu mua GHN"><h2><Truck size={22} />Giao nhận thiết bị thu mua</h2><ShopNotice error={error} returnTo={staff ? "/operations/trade-in" : `/trade-in/requests/${requestId}`} />
    {!room && !error && <p role="status">Đang tải giao nhận thu mua…</p>}{room && <><p className="carrier-test-label">GHN STAGING · KHÔNG LẤY / GIAO HÀNG THẬT</p><p>{room.fee_policy}</p>
      {room.delivery_method === "DROP_OFF" ? <p>Bạn chọn mang máy đến điểm tiếp nhận ReLoop. Không tạo vận đơn lấy máy; nhân viên kho xác nhận tiếp nhận trực tiếp.</p> : <C2BLeg key={`${requestId}-INBOUND`} room={room} direction="INBOUND" staff={staff} admin={admin} reload={load} changed={changed} />}
      {room.return_required && <C2BLeg key={`${requestId}-RETURN`} room={room} direction="RETURN" staff={staff} admin={admin} reload={load} changed={changed} />}
      {!room.return_required && <p className="checkout-help">Nếu từ chối báo giá chính thức, bạn xác nhận địa chỉ nhận lại máy; ReLoop tạo vận đơn riêng chiều kho → khách.</p>}</>}
  </section>;
}

function C2BLeg({ room, direction, staff, admin, reload, changed }: { room: Room; direction: "INBOUND" | "RETURN"; staff: boolean; admin: boolean; reload: () => Promise<void>; changed?: () => unknown }) {
  const address = direction === "INBOUND" ? room.pickup_address : room.return_address;
  const canEdit = direction === "INBOUND" ? room.can_edit_inbound : room.can_edit_return;
  const shipment = room.shipments.filter(row => row.direction === direction).sort((a, b) => b.attempt - a.attempt)[0];
  const [editing, setEditing] = useState(false); const [draft, setDraft] = useState<ShippingAddress>(emptyAddress); const [version, setVersion] = useState(0);
  const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(); const [notice, setNotice] = useState("");
  const [parcel, setParcel] = useState({ weight_g: 500, length_cm: 35, width_cm: 25, height_cm: 10 });
  const [quoteResult, setQuote] = useState<{ key: string; data: ShippingQuote }>(); const [clock, setClock] = useState(Date.now());
  const key = JSON.stringify({ direction, version: room.version, parcel }); const quote = quoteResult && quoteResult.key === key && Date.parse(quoteResult.data.expires_at) > clock ? quoteResult.data : undefined;
  useEffect(() => { const timer = setInterval(() => setClock(Date.now()), 1000); return () => clearInterval(timer); }, []);
  async function save(event: FormEvent) {
    event.preventDefault(); if (pending) return; setPending(true); setError(null);
    try { await apiRequest(`/trade-in-shipping/${room.request_id}/address`, { method: "PUT", body: JSON.stringify({ direction, address: draft, expected_version: version, confirmed: true }) }); setEditing(false); setNotice("Đã lưu địa chỉ giao nhận. Chưa tạo vận đơn."); await reload(); changed?.(); }
    catch (error) { setError(error); } finally { setPending(false); }
  }
  async function action(path: string, body: object, message: string) {
    if (pending) return; setPending(true); setError(null); setNotice("");
    try { await apiRequest(path, { method: "POST", body: JSON.stringify(body) }); await reload(); changed?.(); setNotice(message); setQuote(undefined); }
    catch (error) { setError(error); await reload(); } finally { setPending(false); }
  }
  async function estimate(event: FormEvent) {
    event.preventDefault(); if (pending) return; setPending(true); setError(null); setQuote(undefined);
    try { const data = await apiRequest<ShippingQuote>(`/trade-in-shipping/${room.request_id}/quote`, { method: "POST", body: JSON.stringify({ direction, ...parcel }) }); setClock(Date.now()); setQuote({ key, data }); }
    catch (error) { setError(error); } finally { setPending(false); }
  }
  async function print() {
    const popup = window.open("about:blank", "_blank"); if (popup) popup.opener = null; setPending(true); setError(null);
    try { const data = await apiRequest<{ url: string }>(`/shipping/shipments/${shipment!.id}/label-url`, { method: "POST", body: "{}" }); if (!data.url.startsWith("https://dev-online-gateway.ghn.vn/a5/public-api/printA5?token=")) throw Error("Nhãn không thuộc GHN staging."); if (popup) popup.location.href = data.url; else setNotice("Cho phép cửa sổ bật lên rồi bấm in lại."); }
    catch (error) { popup?.close(); setError(error); } finally { setPending(false); }
  }
  return <div className="c2b-shipping-leg" data-direction={direction}><h3>{direction === "INBOUND" ? "1. Gửi máy: Khách → kho ReLoop" : "2. Nhận lại máy: Kho ReLoop → khách"}</h3>
    <ShopNotice error={error} returnTo={`/trade-in/requests/${room.request_id}`} />{notice && <p role="status">{notice}</p>}
    {address ? <div className="c2b-address-summary"><strong>{address.name} · {address.phone}</strong><p>{address.address}, {address.ward}, {address.province}</p></div> : <p>{staff ? "Chờ khách xác nhận địa chỉ theo tỉnh/thành và phường/xã." : "Bổ sung địa chỉ đầy đủ bên dưới để ReLoop chuẩn bị giao nhận."}</p>}
    {!staff && canEdit && !editing && <button type="button" className="btn-secondary" disabled={pending} onClick={() => { setDraft(address || emptyAddress); setVersion(room.version); setEditing(true); }}>{address ? "Sửa địa chỉ giao nhận" : direction === "INBOUND" ? "Thêm địa chỉ lấy máy" : "Xác nhận địa chỉ nhận lại máy"}</button>}
    {editing && <form onSubmit={save} className="c2b-address-form"><div className="checkout-fields"><label>Họ tên liên hệ<input name="c2b_contact_name" minLength={2} maxLength={100} required value={draft.name} onChange={e => setDraft({ ...draft, name: e.target.value })} /></label><label>Số điện thoại<input name="c2b_contact_phone" type="tel" pattern="(0[35789][0-9]{8}|\+84[35789][0-9]{8})" required value={draft.phone} onChange={e => setDraft({ ...draft, phone: e.target.value })} /></label><GhnAddressFields value={draft} onChange={setDraft} /><label className="checkout-full">Số nhà, tên đường<input name="c2b_street" minLength={5} maxLength={350} required value={draft.address} onChange={e => setDraft({ ...draft, address: e.target.value })} /></label></div><label className="carrier-confirm"><input type="checkbox" required name="c2b_address_confirmed" />Tôi xác nhận địa chỉ và thông tin liên hệ này chính xác.</label>{version !== room.version && <p role="alert">Địa chỉ vừa thay đổi. Đóng form và mở lại trước khi lưu.</p>}<div className="checkout-action-row"><button className="btn-primary" disabled={pending || version !== room.version}>{pending ? "Đang lưu…" : "Lưu địa chỉ giao nhận"}</button><button type="button" className="btn-secondary" onClick={() => setEditing(false)}>Đóng</button></div></form>}
    {admin && canEdit && address && (!shipment || shipment.status === "CANCELLED") && <><form onSubmit={estimate} className="admin-form c2b-parcel-form"><p>Cân đo cả hộp và phụ kiện trước khi tạo vận đơn. Phí dưới đây do ReLoop chịu trong bản thử nghiệm.</p><div className="admin-form-grid">{Object.entries({ weight_g: "Khối lượng (g)", length_cm: "Dài (cm)", width_cm: "Rộng (cm)", height_cm: "Cao (cm)" }).map(([name, label]) => <label key={name}>{label}<input type="number" name={`c2b_${name}`} required step={1} min={name === "weight_g" ? 100 : 1} max={name === "weight_g" ? 19999 : 150} value={parcel[name as keyof typeof parcel]} onChange={e => setParcel({ ...parcel, [name]: Number(e.target.value) })} /></label>)}</div><button className="btn-secondary" disabled={pending || !room.connection.ready}>{pending ? "Đang xử lý…" : "Tính phí GHN thu mua"}</button></form>{quote && <form className="c2b-create-form" onSubmit={event => { event.preventDefault(); void action(`/trade-in-shipping/${room.request_id}/shipment`, { direction, shipping_quote_id: quote.id, expected_fee: quote.fee, confirmed: true }, "Đã tạo vận đơn GHN staging. Không thu COD hoặc gọi shipper thật."); }}><p>Cước GHN staging: <strong>{money(quote.fee)}</strong> · Hiệu lực đến {new Date(quote.expires_at).toLocaleTimeString("vi-VN")}. COD: <strong>0₫</strong>.</p><label className="carrier-confirm"><input type="checkbox" name="c2b_shipment_confirmed" required />Tôi xác nhận đúng chiều vận chuyển, kiện hàng và chỉ tạo trên GHN staging.</label><button className="btn-primary" disabled={pending}>Tạo vận đơn thu mua thử nghiệm</button></form>}</>}
    {shipment && <><dl className="carrier-facts"><div><dt>Trạng thái GHN</dt><dd>{shipment.status_label}</dd></div><div><dt>Mã vận đơn GHN</dt><dd>{shipment.carrier_code || "Chưa xác định · cần đồng bộ"}</dd></div><div><dt>Mã tham chiếu</dt><dd>{shipment.partner_reference}</dd></div><div><dt>COD</dt><dd>0₫ · Tiền thu mua được chi trả riêng</dd></div>{staff && <div><dt>Cước GHN khi tạo</dt><dd>{shipment.actual_fee == null ? "Chưa xác định" : money(shipment.actual_fee)}</dd></div>}{shipment.webhook_received_at && <div><dt>Đã nhận webhook GHN</dt><dd>{new Date(shipment.webhook_received_at).toLocaleString("vi-VN")}</dd></div>}</dl>{shipment.last_error && <p role="alert">{shipment.last_error}</p>}<div className="checkout-action-row"><button type="button" className="btn-secondary" disabled={pending} onClick={() => admin ? action(`/admin/shipments/${shipment.id}/sync`, {}, "Đã đối chiếu vận đơn với GHN staging.") : reload()}><RefreshCw size={16} />{admin ? "Đồng bộ GHN thu mua" : "Cập nhật giao nhận"}</button>{shipment.carrier_code && (!staff || admin) && <button type="button" className="btn-secondary" disabled={pending} onClick={print}>In nhãn thu mua GHN</button>}</div>
      {admin && ["CREATED", "ACCEPTED", "PICKING_UP"].includes(shipment.status) && <form className="carrier-cancel" onSubmit={event => { event.preventDefault(); void action(`/admin/shipments/${shipment.id}/cancel`, { confirmed: true }, "Đã yêu cầu hủy và đối chiếu GHN. Hồ sơ thu mua vẫn được giữ."); }}><label className="carrier-confirm"><input type="checkbox" name="c2b_cancel_confirmed" required />Yêu cầu hủy vận đơn trước khi GHN lấy máy.</label><button className="btn-secondary" disabled={pending}>Hủy vận đơn thu mua GHN</button></form>}
      {shipment.events.length > 0 && <ol className="carrier-events">{shipment.events.filter(event => event.applied).slice(0, 8).map(event => <li key={event.id}><strong>{event.status_label}</strong><p>{event.note}</p><time>{new Date(event.occurred_at).toLocaleString("vi-VN")}</time></li>)}</ol>}</>}
    {direction === "INBOUND" && room.status === "WAREHOUSE_ARRIVED" && <p className="quote-notice">GHN đã giao kiện đến kho. Nhân viên cần kiểm tra niêm phong và xác nhận đúng thiết bị trước khi kiểm định.</p>}
    {room.shipments.filter(row => row.direction === direction).length > 1 && <p className="checkout-help">Đã lưu lịch sử {room.shipments.filter(row => row.direction === direction).length} lần tạo vận đơn cho chiều này; mã đang hiển thị là lần mới nhất.</p>}
  </div>;
}
