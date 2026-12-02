"use client";

import Link from "next/link";
import { useRef, useState } from "react";
import { ChevronRight, Ticket, Wallet, X } from "lucide-react";
import { CheckoutBenefits } from "@/lib/checkout-benefits";
import { money } from "@/lib/shop-api";
import { ShopNotice } from "./shop-notice";

type Props = {
  data?: CheckoutBenefits; error?: unknown; loading: boolean; disabled?: boolean; code?: string; useWallet?: boolean; waitingMessage?: string;
  onCode: (code: string) => void; onWallet: (enabled: boolean) => void; refresh: () => void;
  validateCode: (code: string) => Promise<CheckoutBenefits>;
};

export function CheckoutBenefitsPanel({ data, error, loading, disabled, code = "", useWallet = false, onCode, onWallet, refresh, validateCode, waitingMessage }: Props) {
  const dialog = useRef<HTMLDialogElement>(null);
  const [draft, setDraft] = useState("");
  const [manual, setManual] = useState("");
  const [manualError, setManualError] = useState("");
  const [checking, setChecking] = useState(false);
  const usable = data?.vouchers.filter(item => item.eligible) || [];
  const selected = data?.vouchers.find(item => item.code === code);
  function open() { setDraft(code); setManual(""); setManualError(""); dialog.current?.showModal(); }
  async function check() {
    if (checking || !manual.trim()) return;
    setChecking(true); setManualError("");
    try {
      const result = await validateCode(manual.trim().toUpperCase());
      if (result.selected_error) { setManualError(result.selected_error); return; }
      onCode(result.selected_code); dialog.current?.close();
    } catch { setManualError("Chưa kiểm tra được mã. Vui lòng thử lại."); } finally { setChecking(false); }
  }
  return <section className="checkout-panel checkout-benefits"><h2><Ticket size={22} />Voucher & số dư ReLoop</h2>
    <ShopNotice error={error} returnTo="/cart" />
    {loading ? <p role="status">Đang kiểm tra voucher và số dư của bạn…</p> : error ? <button type="button" className="btn-secondary" onClick={refresh}>Thử tải lại ưu đãi</button> : data ? <>
      <button type="button" className="voucher-select-trigger" disabled={disabled} onClick={open}><Ticket size={21} /><span><strong>{code && !data.selected_error ? `Đã chọn · Giảm ${money(data.shipping_discount)} phí giao hàng` : "Chọn hoặc nhập voucher"}</strong><small>{code || `${usable.length} voucher đủ điều kiện cho đơn này`}</small></span><ChevronRight size={20} /></button>
      {data.selected_error && <p className="voucher-condition-error" role="alert">{data.selected_error} <button type="button" onClick={() => onCode("")}>Bỏ mã này</button></p>}
      {!code && data.recommended_code && <button type="button" className="checkout-text-button voucher-recommendation" disabled={disabled} onClick={() => onCode(data.recommended_code!)}>Dùng voucher tốt nhất: giảm {money(usable[0]?.discount || 0)} phí giao hàng</button>}
      {selected && !data.selected_error && <p className="checkout-help">Giảm tối đa {money(selected.amount)}; thực giảm {money(data.shipping_discount)} trên phí vận chuyển {money(data.shipping_fee)}. <button type="button" className="checkout-text-button" disabled={disabled} onClick={() => onCode("")}>Bỏ chọn</button></p>}
      <label className="wallet-checkout-choice"><Wallet size={22} /><span><strong>Dùng số dư Ví ReLoop</strong><small>Có {money(data.wallet_balance)} · Dùng tối đa {money(Math.min(data.wallet_balance, data.subtotal))} cho tiền hàng</small></span><input type="checkbox" aria-label="Dùng số dư Ví ReLoop" checked={useWallet} disabled={disabled || data.wallet_balance === 0} onChange={event => onWallet(event.target.checked)} /></label>
      <p className="checkout-help">Quà vòng quay đã cộng ví thì bật dùng số dư ở đây. Voucher giao hàng và số dư ví có thể dùng cùng nhau. <Link href="/vouchers">Kho voucher →</Link> · <Link href="/wallet">Xem ví →</Link></p>
    </> : <p>{waitingMessage || 'Chọn sản phẩm để kiểm tra ưu đãi.'}</p>}
    <dialog ref={dialog} className="voucher-dialog" aria-labelledby="voucher-dialog-title" onClick={event => { if (event.target === event.currentTarget) dialog.current?.close(); }}><div className="voucher-dialog-body"><header><div><h2 id="voucher-dialog-title">Chọn voucher ReLoop</h2><p>Voucher giao hàng giảm riêng phí vận chuyển.</p></div><button type="button" aria-label="Đóng kho voucher" onClick={() => dialog.current?.close()}><X size={22} /></button></header>
      <div className="voucher-manual"><label htmlFor="checkout-voucher-code">Mã voucher<input id="checkout-voucher-code" placeholder="Nhập mã PLAY-…" maxLength={40} value={manual} onChange={event => { setManual(event.target.value.toUpperCase()); setManualError(""); }} onKeyDown={event => { if (event.key === "Enter") { event.preventDefault(); check(); } }} /></label><button type="button" className="btn-secondary" disabled={checking || !manual.trim()} onClick={check}>{checking ? "Đang kiểm tra…" : "Áp dụng mã"}</button></div>{manualError && <p className="voucher-condition-error" role="alert">{manualError}</p>}
      <div className="voucher-picker-options"><label className="voucher-none"><input type="radio" name="voucher_choice" value="" checked={!draft} onChange={() => setDraft("")} />Không dùng voucher giao hàng</label>
        {data?.vouchers.length ? data.vouchers.map(voucher => <label key={voucher.id} className={`voucher-ticket ${draft === voucher.code ? "is-selected" : ""}`}><span className="voucher-ticket-value"><Ticket size={23} /><strong>{money(voucher.amount)}</strong><small>GIAO HÀNG</small></span><span className="voucher-ticket-content"><strong>Giảm tối đa {money(voucher.amount)} phí vận chuyển</strong><code>{voucher.code}</code><small>Tiền hàng từ {money(data.minimum_order)} · 1 lần sử dụng</small><small>Hạn: {new Date(voucher.expires_at).toLocaleString("vi-VN")}</small>{voucher.eligible ? <b>Đơn này giảm {money(voucher.discount)}</b> : <span className="voucher-condition-error">{voucher.reason}</span>}</span><input type="radio" name="voucher_choice" aria-label={`Chọn voucher ${voucher.code}`} checked={draft === voucher.code} disabled={!voucher.eligible} onChange={() => setDraft(voucher.code)} /></label>) : <p className="voucher-empty">Bạn chưa có voucher giao hàng. Phần thưởng vào ví được dùng bằng công tắc số dư tại checkout.</p>}
      </div><footer><Link href="/learn">Học & nhận thêm quà →</Link><button type="button" className="btn-primary" disabled={checking || (draft !== "" && !data?.vouchers.some(voucher => voucher.code === draft && voucher.eligible))} onClick={() => { onCode(draft); dialog.current?.close(); }}>Áp dụng lựa chọn</button></footer>
    </div></dialog>
  </section>;
}
