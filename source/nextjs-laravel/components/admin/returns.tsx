"use client";

import Link from "next/link";
import { ArrowRight, RefreshCw } from "lucide-react";
import { Page, dateTime, shortId, useAdminData } from "@/lib/admin-api";
import { money } from "@/lib/shop-api";
import { returnReasons, returnStatuses } from "@/lib/returns-api";
import { AdminFeedback, AdminHeading, AdminLoading, EmptyState, Pagination, StatusBadge } from "./ui";
import { TableFilters, useAdminQuery } from "./query";

type CaseRow = { return_id: string; order_id: string; status: string; product_name: string; reason: string; refund_amount: number; wallet_refund_amount?:number; created_at: string; evidence_count: number; customer?: { full_name: string; email: string } };

export function AdminReturns() {
  const { params, set, query } = useAdminQuery(); const { data, error, loading, refresh } = useAdminData<Page<CaseRow>>(`/admin/workspace/returns?${query}`);
  return <main><AdminHeading title="Trả hàng & hoàn tiền" description="Xét duyệt bằng chứng, điều phối gửi trả và đối soát hoàn tiền theo từng hồ sơ."><button disabled={loading} className="btn-secondary" onClick={refresh}><RefreshCw size={16} />Cập nhật</button></AdminHeading><section className="admin-panel"><TableFilters query={params.get("q") || ""} set={set} placeholder="Tìm mã yêu cầu, đơn hàng hoặc khách hàng"><select aria-label="Lọc trạng thái trả hàng" value={params.get("status") || ""} onChange={event => set({ status: event.target.value })}><option value="">Tất cả trạng thái</option>{Object.entries(returnStatuses).map(([value, label]) => <option value={value} key={value}>{label}</option>)}</select></TableFilters><AdminFeedback error={error} />{loading ? <AdminLoading /> : data?.data.length ? <div className="admin-table-wrap"><table className="admin-table"><thead><tr><th>Hồ sơ / sản phẩm</th><th>Khách hàng</th><th>Lý do</th><th>Trạng thái</th><th>Giá trị đề nghị</th><th /></tr></thead><tbody>{data.data.map(item => <tr key={item.return_id}><td><Link className="admin-row-title" href={`/admin/returns/${item.return_id}`}>#{shortId(item.return_id)}</Link><small>{item.product_name}</small><small>{dateTime(item.created_at)}</small></td><td>{item.customer?.full_name || "—"}<small>{item.customer?.email}</small></td><td>{returnReasons[item.reason] || item.reason}<small>{item.evidence_count} bằng chứng</small></td><td><StatusBadge status={item.status} label={returnStatuses[item.status]} /></td><td className="admin-money">{money(Number(item.refund_amount)+Number(item.wallet_refund_amount||0))}</td><td><Link className="admin-text-link" href={`/admin/returns/${item.return_id}`}>Xử lý hồ sơ<ArrowRight size={14} /></Link></td></tr>)}</tbody></table></div> : !error && <EmptyState title="Chưa có yêu cầu phù hợp">Các yêu cầu hỗ trợ sau mua sẽ được tập hợp tại đây để quản trị viên xét duyệt.</EmptyState>}<Pagination page={data} onChange={page => set({ page: String(page) })} /></section></main>;
}
