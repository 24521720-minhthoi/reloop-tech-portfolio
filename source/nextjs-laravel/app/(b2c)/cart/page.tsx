"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { ShoppingCart, Trash2 } from "lucide-react";
import { getAccessToken, loginUrl } from "@/lib/api-client";
import { CartItem, getCart, money, removeFromCart } from "@/lib/shop-api";
import {HelpCard,Recommendations} from "@/components/discovery/product-advice";
import { ShopNotice } from "@/components/shop-notice";
import { CheckoutBenefitsPanel } from "@/components/checkout-benefits";
import { useCheckoutBenefits } from "@/lib/checkout-benefits";

export default function CartPage() {
  const router = useRouter();
  const [items, setItems] = useState<CartItem[]>([]);
  const [selected, setSelected] = useState<string[]>([]);
  const [rewardCode, setRewardCode] = useState("");
  const [useWallet, setUseWallet] = useState(false);
  const benefits = useCheckoutBenefits(selected, "STANDARD", rewardCode, useWallet);
  const [loading, setLoading] = useState(true);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<unknown>(null);
  useEffect(() => {
    if (!getAccessToken()) { router.replace(loginUrl("/cart")); return; }
    let active = true;
    const query = new URLSearchParams(window.location.search);
    setRewardCode(query.get("voucher") || ""); setUseWallet(query.get("wallet") === "1");
    getCart().then(cart => {
      if (active) { setItems(cart.items); setSelected(cart.items.map(item => item.listing_id)); }
    }).catch(error => { if (active) setError(error); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [router]);
  async function remove(ids: string[]) {
    if (pending) return;
    setPending(true); setError(null);
    try {
      for (const id of ids) {
        await removeFromCart(id);
        setItems(prev => prev.filter(item => item.listing_id !== id));
        setSelected(prev => prev.filter(value => value !== id));
      }
    } catch (error) { setError(error); }
    finally { setPending(false); }
  }
  const total = items.filter(item => selected.includes(item.listing_id)).reduce((sum, item) => sum + Number(item.listing.price), 0);
  return <main className="mx-auto w-full max-w-5xl px-4 py-10 sm:px-6">
    <Link href="/shop" className="text-sm font-bold text-emerald-700">← Tiếp tục mua sắm</Link>
    <h1 className="mt-5 flex items-center gap-3 text-3xl font-black"><ShoppingCart />Giỏ hàng của bạn</h1>
    <ShopNotice error={error} returnTo="/cart" />
    {loading ? <p role="status" className="py-12 text-slate-500">Đang tải giỏ hàng…</p> : <>
      {!items.length && !error && <div className="mt-8 rounded-3xl border border-slate-200 bg-white p-10 text-center"><p>Giỏ hàng của bạn đang trống.</p><Link href="/shop" className="mt-4 inline-block font-bold text-emerald-700">Khám phá sản phẩm →</Link></div>}
      {items.length > 0 && <>
        <div className="mt-6 flex items-center justify-between gap-4 text-sm">
          <label className="flex items-center gap-2"><input type="checkbox" checked={selected.length === items.length} disabled={pending} onChange={event => setSelected(event.target.checked ? items.map(item => item.listing_id) : [])} />Chọn tất cả ({items.length})</label>
          <button disabled={pending || !selected.length} onClick={() => remove(selected)} className="font-semibold text-rose-700 disabled:opacity-50">Xóa mục đã chọn</button>
        </div>
        <div className="mt-4 space-y-3">
          {items.map(item => <article key={item.item_id} className="flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5">
            <input type="checkbox" aria-label={`Chọn ${item.listing.title}`} checked={selected.includes(item.listing_id)} disabled={pending} onChange={event => setSelected(prev => event.target.checked ? [...prev, item.listing_id] : prev.filter(id => id !== item.listing_id))} />
            <div className="flex-1"><Link href={`/products/${item.listing_id}`} className="font-bold">{item.listing.title}</Link><p className="mt-1 text-xs text-slate-500">{item.listing.grade_label_vn}</p><p className="mt-2 font-black text-emerald-600">{money(item.listing.price)}</p></div>
            <button disabled={pending} aria-label={`Xóa ${item.listing.title}`} onClick={() => remove([item.listing_id])} className="rounded-xl p-3 text-rose-700 hover:bg-rose-50 disabled:opacity-50"><Trash2 className="h-5 w-5" /></button>
          </article>)}
        </div>
        <div className="mt-6"><CheckoutBenefitsPanel {...benefits} disabled={pending} code={rewardCode} useWallet={useWallet} onCode={setRewardCode} onWallet={setUseWallet} /></div>
        {benefits.data && <p className="checkout-help mt-3">Tiền hàng {money(benefits.data.subtotal)} · Giao tiêu chuẩn dự kiến {money(benefits.data.shipping_fee)} · Voucher giảm {money(benefits.data.shipping_discount)} · Dùng ví {money(benefits.data.wallet_applied)}. Kiểm tra lại giao nhận ở bước thanh toán.</p>}
        <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-6">
          <p>Tổng dự kiến ({selected.length} thiết bị): <strong className="text-2xl text-emerald-600">{benefits.loading ? "Đang tính…" : money(benefits.data?.total_amount ?? total)}</strong></p>
          <button disabled={pending || !selected.length || benefits.loading || !benefits.data || !!benefits.data.selected_error} onClick={() => { const query = new URLSearchParams({ items: selected.join(",") }); if (rewardCode) query.set("voucher", rewardCode); if (useWallet) query.set("wallet", "1"); router.push(`/checkout?${query}`); }} className="rounded-xl bg-emerald-600 px-6 py-3 font-bold text-white hover:bg-emerald-700 disabled:opacity-50">Tiến hành đặt hàng →</button>
        </div>
      </>}
    </>}
    <HelpCard/><Recommendations exclude={items.map(item=>item.listing_id)}/>
  </main>;
}
