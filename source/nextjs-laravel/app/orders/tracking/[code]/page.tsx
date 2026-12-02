"use client";
import { InspectionChat } from "@/components/community/inspection-chat";
import { TradeInShipping } from "@/components/trade-in-shipping";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { apiRequest, getAccessToken, loginUrl } from "@/lib/api-client";
import { ShopNotice } from "@/components/shop-notice";

type Tracking = {
  request_id: string;
  tracking_code: string;
  model_name: string;
  current_status: string;
  timeline: { status: string; title: string; description: string; location: string; event_time: string }[];
};

export default function TrackingPage() {
  const { code } = useParams<{ code: string }>();
  const router = useRouter();
  const [tracking, setTracking] = useState<Tracking | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(false);
  const returnTo = `/orders/tracking/${code}`;
  const load = useCallback(async (signal?: AbortSignal) => {
    if (!getAccessToken()) { router.replace(loginUrl(returnTo)); return; }
    setLoading(true); setError(null);
    try { const result = await apiRequest<Tracking>(`/v1/trade-in/${encodeURIComponent(code)}/tracking`, { signal }); if (!signal?.aborted) setTracking(result); }
    catch (error) { if (!signal?.aborted) setError(error); }
    finally { if (!signal?.aborted) setLoading(false); }
  }, [code, returnTo, router]);
  useEffect(() => { const controller = new AbortController(); load(controller.signal); return () => controller.abort(); }, [load]);
  return <main className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
    <Link href="/trade-in" className="font-bold text-emerald-700">← Thu cũ đổi mới</Link>
    <h1 className="mt-5 text-3xl font-black">Theo dõi yêu cầu thu mua</h1>
    <ShopNotice error={error} returnTo={returnTo} />
    {loading && <p role="status" className="mt-6 text-slate-500">Đang cập nhật lộ trình…</p>}
    {tracking && <section className="mt-6 rounded-3xl border border-slate-200 bg-white p-6">
      <h2 className="text-xl font-bold">{tracking.model_name}</h2>
      <p className="mt-3 break-all text-sm">Mã yêu cầu: {tracking.request_id}</p>
      <p className="mt-2 text-sm">Mã vận đơn: {tracking.tracking_code || "Chưa được cấp"}</p>
      <ol className="mt-8 space-y-6 border-l-2 border-emerald-200 pl-5">{tracking.timeline.map((event,index) => <li key={index}>
        <h3 className="font-bold text-emerald-800">{event.title}</h3>
        <p className="mt-1 text-sm text-slate-600">{event.description}</p>
        <p className="mt-2 text-xs text-slate-500">{event.event_time ? new Date(event.event_time).toLocaleString("vi-VN") : ""}{event.location ? ` • ${event.location}` : ""}</p>
      </li>)}</ol>
      {!tracking.timeline.length && <p className="mt-6 text-sm text-slate-500">Chưa có cập nhật vận chuyển.</p>}
    </section>}
    {tracking && <><div className="mt-6"><TradeInShipping requestId={tracking.request_id} changed={load}/></div><Link className="btn-secondary mt-5" href={`/trade-in/requests/${tracking.request_id}#trade-in-quote-${tracking.request_id}`}>Xem báo giá & phản hồi</Link><InspectionChat requestId={tracking.request_id}/><Link className="store-text-link mt-5" href={`/support/cases/new?kind=C2B&request=${tracking.request_id}`}>Khiếu nại / Hỗ trợ →</Link></>}
    <button disabled={loading} onClick={() => load()} className="mt-6 rounded-xl bg-emerald-600 px-5 py-3 font-bold text-white disabled:opacity-50">Cập nhật trạng thái</button>
  </main>;
}
