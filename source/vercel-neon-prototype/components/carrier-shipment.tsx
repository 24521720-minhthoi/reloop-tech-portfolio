"use client";

import { FormEvent, useCallback, useEffect, useState } from "react";
import { ExternalLink, RefreshCw, Truck } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { CarrierConnection, money } from "@/lib/shop-api";
import { ShopNotice } from "./shop-notice";

type Parcel = { weight_g: number; length_cm: number; width_cm: number; height_cm: number };
type Shipment = { id: string; mode: string; carrier_code?: string; partner_reference: string; status: string; status_label: string; operation?: string; cod_amount: number; quoted_fee: number; actual_fee?: number; last_error?: string; synced_at?: string; events: { id: number; status_label: string; note: string; applied: boolean; occurred_at: string }[] };
type Result = { can_request_return?:boolean; connection: CarrierConnection; shipment: Shipment | null; parcel: Parcel };

export function GhnConnectionCard() {
  const [connection, setConnection] = useState<CarrierConnection>(); const [pending, setPending] = useState(false);
  const [error, setError] = useState<unknown>(); const [notice, setNotice] = useState("");
  useEffect(() => { apiRequest<CarrierConnection>("/shipping/options").then(setConnection).catch(() => {}); }, []);
  if (connection?.mode !== "ghn_staging") return null;
  return <section className="admin-panel ghn-connection"><strong>Giao Hàng Nhanh · Môi trường thử nghiệm</strong><p>Chỉ kết nối GHN staging. Không tạo vận đơn trên hệ thống giao hàng thật.</p><p>{connection.ready ? "Đã điền cấu hình. Bấm kiểm tra để xác thực quyền truy cập kho." : "Chưa đủ cấu hình: điền GHN_STAGING_TOKEN và GHN_STAGING_SHOP_ID trong .env rồi tải lại trang."}</p><ShopNotice error={error} returnTo="/admin/orders" />{notice && <p role="status">{notice}</p>}<button type="button" className="btn-secondary" disabled={pending || !connection.ready} onClick={async () => {
    setPending(true); setError(null); setNotice("");
    try { const result = await apiRequest<{ message: string; shop: { name: string; shop_id: number } }>("/admin/shipping/check", { method: "POST", body: "{}" }); setNotice(`${result.message} Kho: ${result.shop.name} · Shop ID ${result.shop.shop_id}`); }
    catch (error) { setError(error); } finally { setPending(false); }
  }}>{pending ? "Đang xác thực…" : "Kiểm tra kết nối GHN"}</button></section>;
}

export function CarrierShipmentPanel({ orderId, admin = false, eligible = false, changed }: { orderId: string; admin?: boolean; eligible?: boolean; changed?: () => void }) {
  const [data, setData] = useState<Result>(); const [error, setError] = useState<unknown>(); const [pending, setPending] = useState(false); const [notice, setNotice] = useState("");
  const prefix = admin ? "admin" : "buyer";
  const refresh = useCallback(async () => { try { setData(await apiRequest<Result>(`/${prefix}/orders/${orderId}/shipment`)); } catch (error) { setError(error); } }, [prefix, orderId]);
  useEffect(() => { void refresh(); const timer = setInterval(() => { if (!document.hidden) void refresh(); }, 15000); window.addEventListener("focus", refresh); return () => { clearInterval(timer); window.removeEventListener("focus", refresh); }; }, [refresh]);
  const shipment = data?.shipment;
  async function action(path: string, body: object, success: string) {
    if (pending) return; setPending(true); setError(null); setNotice("");
    try { await apiRequest(path, { method: "POST", body: JSON.stringify(body) }); await refresh(); changed?.(); setNotice(success); }
    catch (error) { setError(error); await refresh(); } finally { setPending(false); }
  }
  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); const values = new FormData(event.currentTarget);
    const parcel = Object.fromEntries(["weight_g", "length_cm", "width_cm", "height_cm"].map(key => [key, Number(values.get(key))]));
    await action(`/admin/orders/${orderId}/shipment`, { ...parcel, confirmed: true }, "Đã tạo vận đơn trên GHN staging. Không có shipper thật đến lấy hàng.");
  }
  async function printLabel() {
    // Open synchronously so popup blockers do not discard the label after the API request.
    const popup = window.open("about:blank", "_blank"); if (popup) popup.opener = null;
    setPending(true); setError(null);
    try { const result = await apiRequest<{ url: string }>(`/shipping/shipments/${shipment!.id}/label-url`, { method: "POST", body: "{}" });
      if (!result.url.startsWith("https://dev-online-gateway.ghn.vn/a5/public-api/printA5?token=")) throw Error("Địa chỉ nhãn không phải GHN staging.");
      if (popup) popup.location.href = result.url; else setNotice("Trình duyệt đang chặn cửa sổ in. Cho phép cửa sổ bật lên rồi bấm in lại.");
    } catch (error) { popup?.close(); setError(error); } finally { setPending(false); }
  }
  return <section className={admin ? "admin-panel carrier-panel" : "checkout-panel carrier-panel"}>
    <h2><Truck size={22} />Vận đơn GHN thử nghiệm</h2><p className="carrier-test-label">GHN STAGING · KHÔNG LẤY / GIAO HÀNG THẬT</p><ShopNotice error={error} returnTo={admin ? `/admin/orders/${orderId}` : `/orders/${orderId}`} />{notice && <p role="status">{notice}</p>}
    {!data && !error && <p role="status">Đang tải vận đơn…</p>}
    {data && !shipment && <><p>{eligible ? "Đơn đã đủ điều kiện để quản trị viên tạo vận đơn thử nghiệm." : "Chưa có vận đơn. ReLoop sẽ cập nhật sau khi đơn đủ điều kiện xử lý."}</p>{admin && <><p className="checkout-help">Phí khách đã xác nhận được giữ nguyên. Chênh lệch cước sau khi cân đo do ReLoop chịu; giá trị khai bảo hiểm gửi GHN tối đa 5.000.000₫/kiện.</p>{eligible && data.connection.ready ? <form onSubmit={create} className="admin-form carrier-parcel-form"><div className="admin-form-grid">{[["weight_g", "Khối lượng cả hộp (gram)", 19999], ["length_cm", "Chiều dài (cm)", 150], ["width_cm", "Chiều rộng (cm)", 150], ["height_cm", "Chiều cao (cm)", 150]].map(([name, label, max]) => <label key={name}>{label}<input name={String(name)} type="number" min={name === "weight_g" ? 100 : 1} max={Number(max)} step={1} required defaultValue={data.parcel[name as keyof Parcel]} /></label>)}</div><label className="carrier-confirm"><input type="checkbox" name="parcel_confirmed" required />Tôi đã kiểm tra kiện hàng và xác nhận chỉ tạo vận đơn GHN staging cho đồ án.</label><button className="btn-primary" disabled={pending}>{pending ? "Đang gửi GHN…" : "Tạo vận đơn GHN thử nghiệm"}</button></form> : <p>Kiểm tra trạng thái thanh toán, yêu cầu hủy và cấu hình kho trước khi tạo vận đơn.</p>}</>}</>}
    {shipment && <><dl className="carrier-facts"><div><dt>Trạng thái</dt><dd>{shipment.status_label}</dd></div><div><dt>Mã GHN staging</dt><dd>{shipment.carrier_code || "Đang đối chiếu kết quả tạo"}</dd></div><div><dt>Mã tham chiếu ReLoop</dt><dd>{shipment.partner_reference}</dd></div><div><dt>COD thử nghiệm</dt><dd>{money(shipment.cod_amount)}</dd></div>{admin && <><div><dt>Cước đã báo khách</dt><dd>{money(shipment.quoted_fee)}</dd></div><div><dt>Cước GHN trả khi tạo</dt><dd>{shipment.actual_fee == null ? "Chưa xác định" : money(shipment.actual_fee)}</dd></div></>}{shipment.synced_at && <div><dt>Đồng bộ gần nhất</dt><dd>{new Date(shipment.synced_at).toLocaleString("vi-VN")}</dd></div>}</dl>{shipment.last_error && <p role="alert">{shipment.last_error}</p>}{shipment.operation === "CANCEL_REQUESTED" && <p role="status">Đã yêu cầu hủy; cần đồng bộ để xác nhận kết quả từ GHN.</p>}
    <div className="checkout-action-row">{admin ? <button type="button" className="btn-secondary" disabled={pending} onClick={() => action(`/admin/shipments/${shipment.id}/sync`, {}, "Đã đối chiếu với API GHN staging.")}><RefreshCw size={16} />{pending ? "Đang xử lý…" : "Đồng bộ từ GHN"}</button> : <button type="button" className="btn-secondary" disabled={pending} onClick={refresh}><RefreshCw size={16} />Cập nhật vận đơn</button>}{admin && shipment.carrier_code && <button type="button" className="btn-secondary" disabled={pending} onClick={printLabel}><ExternalLink size={16} />In nhãn GHN staging</button>}</div>
    {admin && ["CREATED", "ACCEPTED", "PICKING_UP", "PICKUP_FAILED", "PICKUP_DELAYED"].includes(shipment.status) && <form className="carrier-cancel" onSubmit={event => { event.preventDefault(); void action(`/admin/shipments/${shipment.id}/cancel`, { confirmed: true }, "Đã gửi yêu cầu hủy và đối chiếu trạng thái GHN. Yêu cầu hủy đơn mua được xử lý riêng bên dưới."); }}><label className="carrier-confirm"><input type="checkbox" required />Xác nhận yêu cầu hủy vận đơn thử nghiệm này.</label><button className="btn-secondary" disabled={pending}>Yêu cầu hủy vận đơn GHN</button></form>}
    {admin && data?.can_request_return && ["PICKED_UP","DELIVERY_FAILED","RETURNING"].includes(shipment.status) && <form className="carrier-cancel" onSubmit={event=>{event.preventDefault();void action(`/admin/shipments/${shipment.id}/request-return`,{confirmed:true},"Đã gửi GHN và đồng bộ kết quả. Chờ hãng xác nhận chuyển hoàn, kho nhận lại và xét duyệt hủy riêng.");}}><p>GHN chỉ chấp nhận chuyển hoàn tại một số mốc trong mạng lưới. Gửi yêu cầu chưa đồng nghĩa đã dừng giao hoặc đã hủy đơn.</p><label className="carrier-confirm"><input type="checkbox" required/>Xác nhận yêu cầu chuyển hoàn về kho cho hồ sơ khách đang chờ xử lý.</label><button className="btn-secondary" disabled={pending||shipment.operation==="RETURN_REQUESTED"}>Yêu cầu GHN chuyển hoàn</button></form>}
    {shipment.operation==="RETURN_REQUESTED"&&<p role="status">Đã gửi yêu cầu chuyển hoàn, đang chờ xác minh kết quả từ GHN. Không gửi lại hoặc tự ghi nhận đã hoàn tiền.</p>}
    <p className="checkout-help">{shipment.cod_amount > 0 ? "Giao thành công và GHN chuyển tiền COD là hai mốc khác nhau. ReLoop chỉ ghi nhận đối soát COD thử nghiệm khi xác minh qua API GHN." : "Vận đơn này không thu COD."}</p>
    {shipment.events?.length > 0 && <ol className="carrier-events">{shipment.events.filter(event => event.applied).slice(0, 15).map(event => <li key={event.id}><strong>{event.status_label}</strong><p>{event.note}</p><time>{new Date(event.occurred_at).toLocaleString("vi-VN")}</time></li>)}</ol>}</>}
  </section>;
}
