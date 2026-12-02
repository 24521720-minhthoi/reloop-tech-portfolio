"use client";
import { InspectionChat } from "@/components/community/inspection-chat";
import { CustomerQuote } from "@/components/community/trade-in-quotes";
import { TradeInShipping } from "@/components/trade-in-shipping";
import { SellerPayout } from "@/components/community/seller-payout";
import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { ClipboardCheck, PackageCheck, Printer, RefreshCw, RotateCcw, Truck } from "lucide-react";
import { apiRequest, getAccessToken, loginUrl } from "@/lib/api-client";
import { money } from "@/lib/shop-api";
import { TradeIn, tradeStatuses } from "@/lib/trade-in-types";
import { usePrivateRealtime } from "@/lib/realtime";
import { ShopNotice } from "@/components/shop-notice";

export default function TradeDetail(){
  const {id}=useParams<{id:string}>(); const router=useRouter();
  const [data,setData]=useState<TradeIn|null>(null); const [error,setError]=useState<unknown>(null); const [loading,setLoading]=useState(true);
  const load=useCallback(async(signal?:AbortSignal)=>{
    if(!getAccessToken()){router.replace(loginUrl('/trade-in/requests/'+id));return;}
    try { const result=await apiRequest<TradeIn>('/v1/trade-in/'+id,{signal}); if(!signal?.aborted){setData(result);setError(null);} }
    catch(error){if(!signal?.aborted)setError(error);}finally{if(!signal?.aborted)setLoading(false);}
  },[id,router]);
  useEffect(()=>{const controller=new AbortController();load(controller.signal);return()=>controller.abort();},[load]);
  usePrivateRealtime(data?.request_id?'trade-in-order.'+data.request_id:undefined,"TradeInQuoteUpdated",load);
  const offer=data?.final_offer;
  return <main className="site-container max-w-6xl py-9"><Link href="/trade-in/requests" className="text-xs font-semibold text-slate-500">← Yêu cầu thu mua của tôi</Link><div className="mt-5 flex flex-wrap justify-between gap-4"><div><p className="eyebrow text-emerald-700">HÀNH TRÌNH THIẾT BỊ</p><h1 className="section-title mt-2">{data?.product_model?.model_name||"Theo dõi thu mua"}</h1><p className="mt-3 break-all text-xs text-slate-400">Mã yêu cầu: {id}</p></div><button disabled={loading} onClick={()=>{setError(null);load();}} className="btn-secondary h-fit"><RefreshCw size={15}/>Cập nhật</button></div><ShopNotice error={error} returnTo={`/trade-in/requests/${id}`}/>{loading&&<p role="status" className="py-10 text-slate-500">Đang tải hồ sơ…</p>}{data?.request_id===id&&<div className="mt-7 grid gap-6 lg:grid-cols-[1.3fr_1fr]"><div className="space-y-6">
    <section className="rounded-xl border border-slate-200 bg-white p-6"><p className="flex items-center gap-2 text-sm font-bold text-emerald-700"><PackageCheck size={18}/>{["ACCEPTED","PAID_OUT"].includes(data.status)?tradeStatuses[data.status]:tradeStatuses[data.logistics_status]||tradeStatuses[data.status]||data.status}</p><div className="mt-6 flex flex-wrap justify-between gap-4 border-t border-slate-100 pt-5"><div><p className="text-xs text-slate-400">Báo giá sơ bộ</p><p className="mt-2 text-xl font-bold text-stone-900">{money(data.preliminary_price)}</p></div><div><p className="text-xs text-slate-400">Mã giao nhận ReLoop</p><p className="mt-2 text-sm font-semibold text-stone-900">{data.tracking_code}</p></div></div><p className="mt-5 text-xs leading-6 text-slate-500">{data.delivery_method==="DOOR_TO_DOOR_PICKUP"?"Lấy máy tại nhà":"Tự gửi tại điểm giao nhận"}{data.pickup_address?` · ${data.pickup_address}`:""}</p></section>
    <TradeInShipping key={`shipping-${id}`} requestId={id} changed={load}/><InspectionChat key={id} requestId={id}/><Link className="store-text-link" href={`/support/cases/new?kind=C2B&request=${id}`}>Khiếu nại / Hỗ trợ hồ sơ này →</Link>
    <CustomerQuote key={id} trade={data} changed={load}/>
    <SellerPayout key={`payout-${id}`} requestId={id}/>
    {data.reverse_shipment&&<section className="rounded-xl border border-amber-200 bg-white p-6"><h2 className="flex items-center gap-2 font-bold text-stone-900"><RotateCcw size={20} className="text-amber-600"/>Hành trình nhận lại máy</h2><p className="mt-4 text-sm font-semibold text-emerald-700">{tradeStatuses[data.reverse_shipment.status]||data.reverse_shipment.status}</p><p className="mt-3 text-xs text-slate-500">Mã chuyển hoàn: <strong>{data.reverse_shipment.tracking_code}</strong></p><p className="mt-3 text-sm">{data.reverse_shipment.recipient_name} · {data.reverse_shipment.recipient_phone}</p><p className="mt-2 text-sm leading-7 text-slate-500">{data.reverse_shipment.return_address}</p><p className="mt-4 border-t border-slate-100 pt-4 text-xs text-slate-400">Lý do: {data.reverse_shipment.rejection_reason}</p></section>}
    {data.inspections?.some(inspection=>inspection.test_results?.length>0)&&<section className="rounded-xl border border-slate-200 bg-white p-6"><h2 className="flex items-center gap-2 font-bold text-stone-900"><ClipboardCheck size={19}/>Biên bản kiểm tra</h2><div className="mt-4 divide-y divide-slate-100">{data.inspections.flatMap(inspection=>inspection.test_results||[]).map((test,index)=><div key={index} className="py-4"><p className="flex items-center justify-between gap-3 text-sm font-semibold">{test.component_name}<span className={`text-xs ${test.pass_status?"text-emerald-700":"text-amber-700"}`}>{test.pass_status?"Đạt":"Cần lưu ý"}</span></p><p className="mt-2 text-xs leading-6 text-slate-500">{test.note}</p></div>)}</div></section>}
    {!offer&&<section className="rounded-xl border border-slate-200 bg-white p-6"><h2 className="font-bold text-stone-900">Chuẩn bị giao nhận thiết bị</h2><p className="mt-3 text-sm leading-7 text-slate-500">Sao lưu dữ liệu, đăng xuất tài khoản, tắt khóa kích hoạt. Chụp ảnh máy và phụ kiện, bọc chống sốc, ghi mã yêu cầu lên kiện. Chờ ReLoop xác nhận lịch hoặc điểm nhận trước khi bàn giao.</p><button onClick={()=>window.print()} className="btn-secondary mt-5"><Printer size={15}/>In thông tin đóng gói</button></section>}
    </div><section className="h-fit rounded-xl border border-slate-200 bg-white p-6"><h2 className="flex items-center gap-2 font-bold text-stone-900"><Truck size={18}/>Dòng thời gian thiết bị</h2><ol className="mt-6 space-y-6 border-l border-slate-200 pl-5">{data.tracking_timeline.map((event,index)=><li key={index} className="relative"><span className="absolute -left-[25px] top-1 h-2 w-2 rounded-full bg-emerald-700"/><h3 className="text-xs font-bold text-stone-900">{event.title}</h3><p className="mt-2 text-xs leading-6 text-slate-500">{event.description}</p><time className="mt-2 block text-xs text-slate-400">{new Date(event.event_time).toLocaleString("vi-VN")}</time></li>)}</ol>{!data.tracking_timeline.length&&<p className="mt-5 text-xs text-slate-500">Chưa có cập nhật giao nhận.</p>}</section></div>}</main>;
}
