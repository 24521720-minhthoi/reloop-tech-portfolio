"use client";

import { useEffect, useState } from "react";
import { apiRequest } from "@/lib/api-client";
import { ShopNotice } from "../shop-notice";

export function StartInspection({ id, changed }: { id: string; changed: () => unknown }) {
  const [people, setPeople] = useState<{ user_id: string; full_name: string }[]>([]); const [selected, setSelected] = useState(""); const [pending, setPending] = useState(false); const [error, setError] = useState<unknown>(null);
  useEffect(() => { const controller = new AbortController(); apiRequest<typeof people>("/operations/inspectors", { signal: controller.signal }).then(items => { setPeople(items); const user = JSON.parse(localStorage.getItem("reloop_user") || "{}"); setSelected(items.find(item => item.user_id === user.user_id)?.user_id || items[0]?.user_id || ""); }).catch(error => { if (!controller.signal.aborted) setError(error); }); return () => controller.abort(); }, []);
  return <section className="admin-panel"><div className="admin-panel-heading"><h2>Phân công kiểm định</h2></div><form className="admin-form admin-panel-body" onSubmit={async event => { event.preventDefault(); if (pending) return; setPending(true); setError(null); try { await apiRequest(`/operations/trade-in/${id}/start-inspection`, { method: "POST", body: JSON.stringify({ inspector_id: selected }) }); changed(); } catch (error) { setError(error); } finally { setPending(false); } }}><ShopNotice error={error} returnTo="/operations/trade-in" /><p className="admin-muted">Chọn người phụ trách trước khi ghi biên bản. Sau khi bắt đầu, khách và kỹ thuật viên có thể trao đổi trong hồ sơ.</p><label>Kỹ thuật viên phụ trách<select value={selected} onChange={event => setSelected(event.target.value)} required><option value="" disabled>Chọn người phụ trách</option>{people.map(person => <option key={person.user_id} value={person.user_id}>{person.full_name}</option>)}</select></label><button className="btn-primary" disabled={pending || !selected}>{pending ? "Đang phân công…" : "Bắt đầu kiểm định & mở chat"}</button></form></section>;
}
