"use client";

import Link from "next/link";
import { Ticket, Wallet } from "lucide-react";
import { useAdminData } from "@/lib/admin-api";
import { money } from "@/lib/shop-api";
import { CustomerGate } from "@/components/community/customer-nav";
import { ShopNotice } from "@/components/shop-notice";

type Reward = { id: string; code: string; kind: string; amount: number; status: string; expires_at: string };
function VoucherWarehouse() {
  const { data, error, loading } = useAdminData<{ rewards: Reward[]; minimum_order: number }>("/buyer/learning");
  const coupons = data?.rewards.filter(item => item.kind === "SHIPPING") || [];
  return <main className="site-container checkout-page"><p className="store-kicker">ƯU ĐÃI CỦA BẠN</p><div className="checkout-heading"><div><h1>Kho voucher ReLoop</h1><p>Voucher giảm phí giao hàng. Quà đã cộng vào ví được dùng bằng số dư tại checkout.</p></div><Link className="btn-secondary" href="/wallet"><Wallet size={19} />Ví ReLoop</Link></div><ShopNotice error={error} returnTo="/vouchers" />{loading && <p role="status">Đang tải kho voucher…</p>}
    {!loading && !error && !coupons.length && <section className="checkout-panel"><h2>Chưa có voucher giao hàng</h2><p>Nếu vòng quay tặng số dư ví, quà đã nằm trong Ví ReLoop. Bật “Dùng số dư Ví ReLoop” khi đặt hàng.</p><Link className="btn-secondary mt-4" href="/learn">Học kiến thức & nhận quà →</Link></section>}
    <div className="voucher-warehouse">{coupons.map(voucher => {
      const available = voucher.status === "ISSUED" && new Date(voucher.expires_at) > new Date();
      const status = voucher.status === "CREDITED" ? "Đã quy đổi vào ví" : voucher.status === "USED" ? "Đã dùng cho đơn hàng" : available ? "Sẵn sàng sử dụng" : "Đã hết hạn";
      return <article className="voucher-ticket" key={voucher.id}><span className="voucher-ticket-value"><Ticket size={24} /><strong>{money(voucher.amount)}</strong><small>GIAO HÀNG</small></span><div className="voucher-ticket-content"><h2>Giảm tối đa {money(voucher.amount)} phí vận chuyển</h2><code>{voucher.code}</code><p>{status}</p><small>Đơn từ {money(data?.minimum_order || 0)} tiền hàng · Hạn: {new Date(voucher.expires_at).toLocaleString("vi-VN")}</small><small>Giảm tối đa bằng phí giao hàng thực tế. Mỗi mã dùng một lần.</small>{available && <Link className="checkout-text-button" href={`/cart?voucher=${encodeURIComponent(voucher.code)}`}>Dùng khi mua hàng →</Link>}</div></article>;
    })}</div><Link className="btn-primary mt-6" href="/cart">Đến giỏ hàng</Link>
  </main>;
}
export default function VouchersPage() { return <CustomerGate><VoucherWarehouse /></CustomerGate>; }
