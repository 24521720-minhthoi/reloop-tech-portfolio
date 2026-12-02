"use client";

import Link from "next/link";
import { FormEvent, useEffect, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { ArrowLeft, Check, CreditCard, MapPin, ShieldCheck, Truck } from "lucide-react";
import { apiRequest, getAccessToken, loginUrl } from "@/lib/api-client";
import { CartItem, CheckoutInput, CheckoutOptions, ShippingQuote, createOrder, getCart, getCheckoutOptions, money } from "@/lib/shop-api";
import { ShopNotice } from "@/components/shop-notice";
import { CheckoutBenefitsPanel } from "@/components/checkout-benefits";
import { useCheckoutBenefits } from "@/lib/checkout-benefits";
import { GhnAddressFields } from "@/components/ghn-address-fields";
import { getAddresses, SavedAddress } from "@/lib/account-api";

export default function CheckoutPage() {
  const router = useRouter();
  const [items, setItems] = useState<CartItem[]>([]);
  const [savedAddresses, setSavedAddresses] = useState<SavedAddress[]>([]);
  const [savedAddressId, setSavedAddressId] = useState("");
  const [options, setOptions] = useState<CheckoutOptions>();
  const [loading, setLoading] = useState(true);
  const [pending, setPending] = useState(false);
  const [review, setReview] = useState(false);
  const submitting = useRef(false);
  const [error, setError] = useState<unknown>(null);
  const [quoteResult, setQuoteResult] = useState<{ key: string; quote: ShippingQuote }>();
  const [quoting, setQuoting] = useState(false);
  const [quoteError, setQuoteError] = useState<unknown>(null);
  const [clock, setClock] = useState(Date.now());
  const [input, setInput] = useState<CheckoutInput>({ shipping_address: { name: "", phone: "", province: "", ward: "", address: "" }, contact_email: "", shipping_method: "STANDARD", payment_method: "COD", customer_note: "", checkout_key: "" });
  const quoteKey = JSON.stringify({ ids: items.map(item => item.listing_id), address: input.shipping_address });
  const quote = quoteResult?.key === quoteKey && Date.parse(quoteResult.quote.expires_at) > clock ? quoteResult.quote : undefined;
  const carrierSelected = input.shipping_method === "CARRIER";
  const fee = carrierSelected ? quote?.fee || 0 : options?.shipping.find(method => method.code === input.shipping_method)?.fee || 0;
  const subtotal = items.reduce((sum, item) => sum + Number(item.listing.price), 0);
  const benefits = useCheckoutBenefits(items.map(item => item.listing_id), input.shipping_method, input.reward_code, input.use_wallet, { shipping_quote_id: quote?.id, shipping_address: input.shipping_address });
  const discount = benefits.data?.shipping_discount || 0;
  const walletApplied = benefits.data?.wallet_applied || 0;
  useEffect(() => {
    if (!getAccessToken()) { router.replace(loginUrl(window.location.pathname + window.location.search)); return; }
    let active = true;
    const query = new URLSearchParams(window.location.search);
    const ids = new Set((query.get("items") || "").split(",").filter(Boolean));
    setInput(current => ({ ...current, reward_code: query.get("voucher") || "", use_wallet: query.get("wallet") === "1" }));
    try {
      const user = JSON.parse(localStorage.getItem("reloop_user") || "{}");
      setInput(current => ({ ...current, contact_email: user.email || "", shipping_address: { ...current.shipping_address, name: user.full_name || "", phone: user.phone || "" } }));
    } catch {}
    Promise.all([getCart(), getCheckoutOptions(), getAddresses().catch(() => [])]).then(([cart, data, addresses]) => {
      if (!active) return;
      const selected = cart.items.filter(item => ids.has(item.listing_id));
      if (!selected.length || selected.length !== ids.size) throw new Error("Sản phẩm đã chọn không còn trong giỏ. Vui lòng quay lại giỏ hàng và chọn lại.");
      setItems(selected); setOptions(data);
      setSavedAddresses(addresses);
      const preferred = addresses.find(address => address.is_default);
      if (preferred) {
        setSavedAddressId(preferred.address_id);
        setInput(current => ({ ...current, shipping_address: { name: preferred.name, phone: preferred.phone, province: preferred.province, ward: preferred.ward, address: preferred.address, province_id: preferred.province_id, ward_id: preferred.ward_id } }));
      }
      if (data.carrier?.mode === 'ghn_staging' && data.carrier.ready) setInput(current => ({ ...current, shipping_method: 'CARRIER' }));
    }).catch(error => { if (active) setError(error); }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [router]);
  useEffect(() => { const timer = setInterval(() => setClock(Date.now()), 1000); return () => clearInterval(timer); }, []);
  async function calculateShipping() {
    if (quoting) return;
    setQuoting(true); setQuoteError(null); setReview(false);
    try {
      const value = await apiRequest<ShippingQuote>("/buyer/shipping/quotes", { method: "POST", body: JSON.stringify({ listing_ids: items.map(item => item.listing_id), shipping_address: input.shipping_address }) });
      setClock(Date.now()); setQuoteResult({ key: quoteKey, quote: value });
    } catch (error) { setQuoteError(error); setQuoteResult(undefined); }
    finally { setQuoting(false); }
  }
  function address(key: keyof CheckoutInput["shipping_address"], value: string) {
    setSavedAddressId("");
    setInput(current => ({ ...current, shipping_address: { ...current.shipping_address, [key]: value } }));
  }
  async function placeOrder(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current || !items.length || !options || benefits.loading || (carrierSelected && !quote)) return;
    if (!benefits.data || benefits.data.selected_error) { setError(new Error(benefits.data?.selected_error || "Vui lòng kiểm tra lại ưu đãi trước khi đặt hàng.")); return; }
    if (!review) { setReview(true); window.scrollTo({ top: 0, behavior: "smooth" }); return; }
    submitting.current = true; setPending(true); setError(null);
    try {
      const ids = items.map(item => item.listing_id);
      const confirmed = { ...input, ...(carrierSelected ? { shipping_quote_id: quote!.id } : {}), expected_total: benefits.data.total_amount, expected_wallet_applied: benefits.data.wallet_applied };
      const payload = JSON.stringify({ ids, ...confirmed, checkout_key: undefined });
      const hash = Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256", new TextEncoder().encode(payload)))).map(value => value.toString(16).padStart(2, "0")).join("");
      const storageKey = `reloop:checkout:${hash}`;
      const key = sessionStorage.getItem(storageKey) || crypto.randomUUID();
      sessionStorage.setItem(storageKey, key);
      const order = await createOrder(ids, { ...confirmed, checkout_key: key });
      router.replace(`/orders/${order.order_id}?placed=1`);
    } catch (error) { setError(error); setReview(false); benefits.refresh(); }
    finally { submitting.current = false; setPending(false); }
  }
  return <main className="checkout-page site-container">
    <Link href="/cart" className="checkout-back"><ArrowLeft size={17} />Giỏ hàng</Link>
    <div className="checkout-heading"><div><p className="store-kicker">HOÀN TẤT ĐƠN HÀNG</p><h1>{review ? "Kiểm tra trước khi đặt hàng" : "Thông tin giao hàng & thanh toán"}</h1><p>Thông tin rõ ràng, kiểm tra đầy đủ trước khi xác nhận.</p></div><ShieldCheck size={36} /></div>
    <ol className="checkout-steps" aria-label="Các bước đặt hàng"><li className="done"><Check size={16} />Giỏ hàng</li><li className={!review ? "current" : "done"}>2. Giao hàng & thanh toán</li><li className={review ? "current" : ""}>3. Kiểm tra & đặt hàng</li></ol>
    <ShopNotice error={error} returnTo="/cart" />
    {loading && <p role="status" className="py-12">Đang tải thông tin đặt hàng…</p>}
    {!loading && items.length > 0 && options && <form onSubmit={placeOrder} className="checkout-layout">
      <div className="checkout-main">
        {!review && savedAddresses.length > 0 && <section className="checkout-panel"><h2><MapPin size={22} />Địa chỉ đã lưu</h2><label className="form-label" htmlFor="saved-address">Chọn địa chỉ nhận hàng<select id="saved-address" className="form-input" value={savedAddressId} onChange={event => {
          setSavedAddressId(event.target.value);
          const address = savedAddresses.find(item => item.address_id === event.target.value);
          if (address) setInput(current => ({ ...current, shipping_address: { name: address.name, phone: address.phone, province: address.province, ward: address.ward, address: address.address, province_id: address.province_id, ward_id: address.ward_id } }));
        }}><option value="">Nhập hoặc chỉnh sửa địa chỉ bên dưới</option>{savedAddresses.map(address => <option key={address.address_id} value={address.address_id}>{address.label} · {address.name} · {address.address}{address.is_default ? " · Mặc định" : ""}</option>)}</select></label><Link href="/account" className="store-text-link mt-4">Quản lý sổ địa chỉ →</Link></section>}
        <section className="checkout-panel"><h2><MapPin size={22} />Thông tin người nhận</h2>{review ? <div className="checkout-review-address"><strong>{input.shipping_address.name} · {input.shipping_address.phone}</strong><p>{input.shipping_address.address}, {input.shipping_address.ward}, {input.shipping_address.province}</p><p>Email: {input.contact_email}</p>{input.customer_note && <p>Ghi chú: {input.customer_note}</p>}<button type="button" className="checkout-text-button" onClick={() => setReview(false)}>Thay đổi thông tin</button></div> : <div className="checkout-fields">
          <label>Họ tên người nhận<input name="recipient_name" autoComplete="shipping name" required minLength={2} maxLength={120} value={input.shipping_address.name} onChange={e => address("name", e.target.value)} /></label>
          <label>Số điện thoại<input name="recipient_phone" type="tel" autoComplete="shipping tel" inputMode="tel" required pattern="(0[35789][0-9]{8}|\+84[35789][0-9]{8})" title="Nhập số điện thoại Việt Nam, ví dụ 0901234567" value={input.shipping_address.phone} onChange={e => address("phone", e.target.value.replace(/[\s.()-]/g, ""))} /></label>
          <label className="checkout-full">Email nhận thông báo<input name="contact_email" type="email" autoComplete="email" required maxLength={255} value={input.contact_email} onChange={e => setInput({ ...input, contact_email: e.target.value })} /><small>Email này nhận xác nhận đặt hàng và thông báo thanh toán.</small></label>
          {carrierSelected ? <GhnAddressFields value={input.shipping_address} onChange={shipping_address => setInput(current => ({ ...current, shipping_address }))} /> : <><label>Tỉnh / Thành phố<input name="province" autoComplete="shipping address-level1" required minLength={2} maxLength={120} placeholder="Ví dụ: Thành phố Hồ Chí Minh" value={input.shipping_address.province} onChange={e => address("province", e.target.value)} /></label>
          <label>Phường / Xã<input name="ward" autoComplete="shipping address-level2" required minLength={2} maxLength={120} value={input.shipping_address.ward} onChange={e => address("ward", e.target.value)} /></label></>}
          <label className="checkout-full">Số nhà, tên đường, tòa nhà<input name="street_address" autoComplete="shipping street-address" required minLength={5} maxLength={500} placeholder="Số nhà, tên đường, căn hộ / tầng nếu có" value={input.shipping_address.address} onChange={e => address("address", e.target.value)} /></label>
          <label className="checkout-full">Ghi chú giao hàng <small>(không bắt buộc)</small><textarea name="customer_note" maxLength={1000} rows={2} value={input.customer_note} onChange={e => setInput({ ...input, customer_note: e.target.value })} /></label>
        </div>}</section>
        <section className="checkout-panel"><h2><Truck size={22} />Phương thức vận chuyển</h2><div className="checkout-choices">{options.carrier?.mode === "ghn_staging" && <label className={carrierSelected ? "selected" : ""}><input type="radio" name="shipping_method" value="CARRIER" disabled={!options.carrier.ready} checked={carrierSelected} onChange={() => { setInput(current => ({ ...current, shipping_method: "CARRIER" })); setReview(false); }} /><span><strong>Giao Hàng Nhanh · Thử nghiệm</strong><small>{options.carrier.ready ? "Tính phí theo địa chỉ và kiện hàng. Không lấy / giao hàng thật." : "Chưa kết nối tài khoản thử nghiệm. Các phương thức bên dưới dùng bảng phí ReLoop."}</small></span><b>{quote ? money(quote.fee) : "Theo địa chỉ"}</b></label>}{options.shipping.map(method => <label key={method.code} className={input.shipping_method === method.code ? "selected" : ""}><input type="radio" name="shipping_method" value={method.code} checked={input.shipping_method === method.code} onChange={() => { setInput({ ...input, shipping_method: method.code }); setReview(false); }} /><span><strong>{method.name}</strong><small>Dự kiến {method.estimate} sau khi bàn giao vận chuyển</small></span><b>{money(method.fee)}</b></label>)}</div>{carrierSelected ? <div className="ghn-quote"><p>Đây là GHN staging: tạo vận đơn để kiểm thử đồ án, không có shipper đến lấy hàng.</p><ShopNotice error={quoteError} returnTo="/checkout" /><button type="button" className="btn-secondary" disabled={quoting || pending || !input.shipping_address.ward_id || !input.shipping_address.name || !input.shipping_address.phone || input.shipping_address.address.length < 5} onClick={calculateShipping}>{quoting ? "Đang lấy phí từ GHN…" : quote ? "Tính lại phí GHN" : "Tính phí GHN"}</button>{quote ? <p role="status">Phí thử nghiệm: <strong>{money(quote.fee)}</strong> · Báo phí có hiệu lực đến {new Date(quote.expires_at).toLocaleTimeString("vi-VN")}. Khối lượng ước tính {quote.parcel.weight_g} g; ReLoop cân đo lại trước khi tạo vận đơn.</p> : <p role="status">Nhập đủ thông tin người nhận và tính phí trước khi kiểm tra đơn hàng. Khi đổi địa chỉ hoặc báo phí hết hạn, bạn cần tính lại.</p>}{input.payment_method === "BANKING" && <p className="payment-sandbox-label">Vận chuyển đang thử nghiệm. Phương thức chuyển khoản SePay bên dưới vẫn chuyển tiền thật; chọn COD nếu chỉ muốn kiểm thử không chuyển tiền.</p>}</div> : <p className="checkout-help">Thời gian dự kiến có thể thay đổi theo địa chỉ và lịch tiếp nhận của đơn vị vận chuyển.</p>}</section>
        <CheckoutBenefitsPanel {...benefits} waitingMessage={carrierSelected && !quote ? "Tính phí GHN trước để kiểm tra voucher giao hàng và số dư ví cho đơn này." : undefined} disabled={pending} code={input.reward_code} useWallet={input.use_wallet} onCode={code => { setInput(current => ({ ...current, reward_code: code })); setReview(false); }} onWallet={use_wallet => { setInput(current => ({ ...current, use_wallet })); setReview(false); }} />
        <section className="checkout-panel"><h2><CreditCard size={22} />Phương thức thanh toán</h2><div className="checkout-choices">{options.payment_methods.map(method => <label key={method.code} className={input.payment_method === method.code ? "selected" : ""}><input type="radio" name="payment_method" value={method.code} checked={input.payment_method === method.code} onChange={() => { setInput({ ...input, payment_method: method.code }); setReview(false); }} /><span><strong>{method.name}</strong><small>{method.description}</small></span></label>)}</div></section>
      </div>
      <aside className="checkout-summary"><h2>Đơn hàng của bạn <span>({items.length} thiết bị)</span></h2><ul>{items.map(item => <li key={item.item_id}><div><strong>{item.listing.title}</strong><small>{item.listing.grade_label_vn} · Số lượng: 1</small></div><b>{money(item.listing.price)}</b></li>)}</ul><dl><div><dt>Tạm tính</dt><dd>{money(subtotal)}</dd></div><div><dt>Phí vận chuyển</dt><dd>{carrierSelected && !quote ? "Chưa tính" : money(fee)}</dd></div>{discount>0&&<div><dt>Voucher giao hàng</dt><dd>−{money(discount)}</dd></div>}{walletApplied>0&&<div><dt>Thanh toán từ Ví ReLoop</dt><dd>−{money(walletApplied)}</dd></div>}<div className="checkout-grand-total"><dt>Còn phải thanh toán</dt><dd>{carrierSelected && !quote ? "Chờ phí vận chuyển" : benefits.loading ? "Đang kiểm tra…" : money(benefits.data?.total_amount ?? subtotal + fee)}</dd></div></dl>
        <p className="checkout-help">{benefits.data?.total_amount === 0 ? "Số dư ví đã đủ thanh toán đơn này. Bạn không cần chuyển khoản hoặc trả thêm khi nhận hàng." : input.payment_method === "COD" ? "Bạn trả đủ tổng tiền khi nhận hàng. Đơn được chuyển sang chờ xác nhận giao hàng sau khi đặt." : "Sau khi đặt hàng, bạn sẽ thấy QR và thời hạn thanh toán 10 phút. Không thanh toán khi đơn đã hết hạn."}</p>
        <button className="btn-primary checkout-place-order" disabled={pending || benefits.loading || !benefits.data || !!benefits.data.selected_error || (carrierSelected && !quote)} type="submit">{pending ? "Đang đặt hàng…" : review ? "Xác nhận đặt hàng" : "Kiểm tra đơn hàng"}</button>
        {review && <button type="button" disabled={pending} className="checkout-text-button mt-4" onClick={() => setReview(false)}>Quay lại chỉnh sửa</button>}
        <p className="checkout-help"><ShieldCheck size={16} />Giá được kiểm tra lại trên hệ thống khi đặt hàng. Mỗi thiết bị đã qua sử dụng là một máy riêng biệt.</p>
      </aside>
    </form>}
    {!loading && !items.length && <Link href="/cart" className="btn-secondary mt-6">Quay lại giỏ hàng và chọn sản phẩm</Link>}
  </main>;
}
