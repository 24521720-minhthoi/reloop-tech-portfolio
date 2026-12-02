"use client";
import { CustomerNav } from "@/components/community/customer-nav";
import { CustomerOrderCancellation } from "@/components/order-cancellation";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { apiRequest, getAccessToken, loginUrl } from "@/lib/api-client";
import { money, Order } from "@/lib/shop-api";
import { ShopNotice } from "@/components/shop-notice";

const statuses: Record<string, string> = { CONFIRMED: "Đã đặt COD · Chờ giao hàng", PENDING_PAYMENT: "Chờ thanh toán", PAID: "Đã thanh toán", EXPIRED: "Đã hết hạn", CANCELLED: "Đã hủy", SHIPPED: "Đang giao hàng", COMPLETED: "Hoàn tất" };
export default function OrdersPage() {
  const router = useRouter();
  const [orders, setOrders] = useState<Order[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<unknown>(null);
  const refresh = useCallback(async () => { try { setOrders(await apiRequest<Order[]>("/buyer/orders")); setError(null); } catch (error) { setError(error); } }, []);
  useEffect(() => {
    if (!orders.some(order => order.cancellation?.status === "REQUESTED" || order.cancellation?.refund_status === "PENDING")) return;
    const update = () => { if (document.visibilityState === "visible") refresh(); };
    const timer = setInterval(update, 15000); window.addEventListener("focus", update);
    return () => { clearInterval(timer); window.removeEventListener("focus", update); };
  }, [orders, refresh]);
  useEffect(() => {
    if (!getAccessToken()) { router.replace(loginUrl("/orders")); return; }
    let active = true;
    apiRequest<Order[]>("/buyer/orders").then(data => { if (active) setOrders(data); })
      .catch(error => { if (active) setError(error); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [router]);
  return <main className="mx-auto w-full max-w-4xl px-4 py-10 sm:px-6">
    <CustomerNav /><div className="flex flex-wrap items-center justify-between gap-4"><div><p className="eyebrow text-emerald-700">TÀI KHOẢN RELOOP</p><h1 className="section-title mt-2">Đơn hàng của tôi</h1></div><Link href="/returns" className="btn-secondary">Trả hàng / Hoàn tiền →</Link></div>
    <ShopNotice error={error} returnTo="/orders" />
    {loading && <p role="status" className="py-10">Đang tải đơn hàng…</p>}
    {!loading && !error && !orders.length && <p className="py-10">Bạn chưa có đơn hàng nào. <Link className="font-bold text-emerald-700" href="/shop">Mua sắm ngay →</Link></p>}
    <div className="mt-6 space-y-4">{orders.map(order => <article key={order.order_id} className="rounded-2xl border border-slate-200 bg-white p-6">
      <p className="break-all text-sm font-bold">Đơn hàng {order.order_id}</p>
      <Link className="mt-3 inline-flex font-bold text-emerald-700" href={`/orders/${order.order_id}`}>{order.status === "PENDING_PAYMENT" ? "Xem đơn & tiếp tục thanh toán →" : "Xem chi tiết đơn hàng →"}</Link>
      <p className="mt-2 text-sm text-slate-500">{statuses[order.status] || order.status}</p>
      <ul className="mt-4 space-y-2 text-sm">{order.items.map(item => <li key={item.listing_id} className="flex justify-between gap-4"><div><span>{item.product_name || "Thiết bị ReLoop"}</span>{(order.return_policy?.can_return||order.return_policy?.can_report_missing)&&<Link href={order.return_policy?.cases?.find(c=>c.listing_id===item.listing_id)?`/returns/${order.return_policy.cases.find(c=>c.listing_id===item.listing_id)!.return_id}`:`/returns/new?order=${order.order_id}&listing=${item.listing_id}`} className="mt-2 block text-xs font-semibold text-emerald-700">{order.return_policy?.cases?.some(c=>c.listing_id===item.listing_id)?"Theo dõi trả hàng / hoàn tiền →":"Yêu cầu trả hàng / hoàn tiền →"}</Link>}{['PAID','SHIPPED','DELIVERED','COMPLETED'].includes(order.status)&&<Link href={`/support/cases/new?kind=B2C&order=${order.order_id}&listing=${item.listing_id}`} className="mt-2 block text-xs font-semibold text-emerald-700">Khiếu nại / Hỗ trợ →</Link>}{(order.fulfillment?.status==='DELIVERED'||['DELIVERED','COMPLETED'].includes(order.status))&&<Link href={`/reviews?listing=${item.listing_id}`} className="mt-2 block text-xs font-semibold text-emerald-700">Đánh giá thiết bị đã nhận →</Link>}</div><span>{money(item.unit_price ?? item.price_at_purchase)}</span></li>)}</ul>
      {order.fulfillment&&<p className="mt-4 text-sm text-slate-600">Giao hàng: {order.fulfillment.status==='DELIVERED'?'Đã nhận hàng':order.fulfillment.status==='SHIPPED'?'Đang giao':'Chờ giao'}{order.fulfillment.tracking_code&&` · ${order.fulfillment.carrier} · ${order.fulfillment.tracking_code}`}</p>}
      <p className="mt-4 border-t border-slate-100 pt-4 text-right text-xl font-black text-emerald-700">{money(order.total_amount)}</p>
      <CustomerOrderCancellation orderId={order.order_id} mode={order.cancellation_mode} data={order.cancellation} changed={refresh} />
    </article>)}</div>
  </main>;
}
