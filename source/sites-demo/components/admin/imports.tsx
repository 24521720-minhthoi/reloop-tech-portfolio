"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Download, FileUp, Search } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { dateTime, Page, useAdminData } from "@/lib/admin-api";
import { money } from "@/lib/shop-api";
import { AdminFeedback, AdminHeading, AdminLoading, Drawer, EmptyState, Pagination } from "./ui";

type Data = { title?: string; category?: string; brand?: string; model_name?: string; source_url?: string; image_url?: string; price_vnd?: string; ram_gb?: string | null; storage_gb?: string | null; color?: string; availability_source?: string; description_text?: string; specs_json?: Record<string,string> };
type Issue = { code: string; message: string; kind?: string };
type Batch = { id: string; file_name: string; sha256: string; status: string; created_at: string; committed_at?: string; summary: { total: number; ready: number; review: number; invalid: number; warnings: number; created?: number; updated?: number; older_skipped?: number } };
type Row = { id: string; row_number: number; status: string; normalized_data: Data; raw_data?: Record<string,unknown>; issues: Issue[]; offer_id?: string; demo_listing_id?: string };
type Offer = { id: string; title: string; payload: Data; issues: Issue[]; needs_review: boolean; demo_listing_id?: string; availability: string };
type Index = { batches: Batch[]; demo_enabled: boolean; offers: number; review: number; demos: number };
const statusLabel: Record<string,string> = { READY:"Đủ điều kiện", REVIEW:"Cần kiểm tra", INVALID:"Có lỗi", PREVIEW:"Đang xem trước", COMMITTED:"Đã nhập catalog", IN_STOCK:"Nguồn còn hàng", OUT_OF_STOCK:"Nguồn hết hàng", PREORDER:"Đặt trước", UNKNOWN:"Chưa rõ" };

export function CatalogImports() {
  const index = useAdminData<Index>("/admin/workspace/imports");
  const [selected,setSelected] = useState(""); const [page,setPage] = useState(1); const [status,setStatus] = useState("");
  const [query,setQuery] = useState(""); const [draft,setDraft] = useState(""); const [mode,setMode] = useState<"batch"|"catalog">("batch");
  const [revision,setRevision] = useState(0); const [file,setFile] = useState<File>(); const [pending,setPending] = useState("");
  const [error,setError] = useState<unknown>(); const [success,setSuccess] = useState(""); const [confirm,setConfirm] = useState(false);
  const [allDemos,setAllDemos] = useState(false); const [chosen,setChosen] = useState<string[]>([]); const [detail,setDetail] = useState<Row>();
  useEffect(() => { if (!selected && index.data?.batches.length) setSelected(index.data.batches[0].id); },[index.data,selected]);
  const batchQuery = new URLSearchParams({page:String(page),q:query,...(status?{status}:{})});
  const batchData = useAdminData<{batch:Batch;rows:Page<Row>}>(selected ? `/admin/workspace/imports/${selected}?${batchQuery}&revision=${revision}` : "/admin/workspace/imports");
  const catalogData = useAdminData<Page<Offer>>(`/admin/workspace/source-offers?page=${page}&q=${encodeURIComponent(query)}&revision=${revision}`);
  const batch = selected ? batchData.data?.batch : undefined;
  const reset = () => { setPage(1);setQuery("");setDraft("");setStatus("");setChosen([]);setConfirm(false);setAllDemos(false); };
  const refresh = () => { setRevision(v=>v+1);index.refresh(); };
  async function run(name:string, action:()=>Promise<void>) {
    if (pending) return; setPending(name);setError(undefined);setSuccess("");
    try { await action(); } catch(error) { setError(error); } finally { setPending(""); }
  }
  async function template() {
    const data = await apiRequest<{headers:string[]}>("/admin/workspace/imports/template");
    const url = URL.createObjectURL(new Blob(["\uFEFF"+data.headers.join(",")+"\r\n"],{type:"text/csv;charset=utf-8"}));
    const link = document.createElement("a");link.href=url;link.download="reloop-crawl-template.csv";link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  }
  async function upload() {
    if(!file) return;
    const form = new FormData();form.append("file",file);
    const result = await apiRequest<Batch>("/admin/workspace/imports",{method:"POST",body:form,signal:AbortSignal.timeout(120000)});
    reset();setMode("batch");setSelected(result.id);refresh();setSuccess(result.status==="COMMITTED"?"File này đã được nhập trước đó. Đã mở lịch sử tương ứng.":"Đã phân tích CSV. Kiểm tra dữ liệu bên dưới trước khi nhập catalog.");
  }
  async function commit() {
    if(!batch) return;
    const result=await apiRequest<Batch>(`/admin/workspace/imports/${batch.id}/commit`,{method:"POST",body:JSON.stringify({sha256:batch.sha256,confirm}),signal:AbortSignal.timeout(120000)});
    setConfirm(false);refresh();setSuccess(`Đã nhập catalog: ${result.summary.created||0} bản ghi mới, ${result.summary.updated||0} cập nhật. Các dòng cần kiểm tra được giữ riêng; chưa niêm yết sản phẩm.`);
  }
  async function demos() {
    if(!batch) return;
    const result=await apiRequest<{created:number;skipped:number}>(`/admin/workspace/imports/${batch.id}/demos`,{method:"POST",body:JSON.stringify({confirm:true,...(!allDemos?{offer_ids:chosen}:{})}),signal:AbortSignal.timeout(120000)});
    setAllDemos(false);setChosen([]);refresh();setSuccess(`Đã niêm yết ${result.created} sản phẩm. Bỏ qua ${result.skipped} bản ghi đã niêm yết hoặc chưa đủ điều kiện. Mở cửa hàng để xem sản phẩm.`);
  }
  const toggle = (id:string) => setChosen(v=>v.includes(id)?v.filter(x=>x!==id):[...v,id]);
  return <>
    <AdminHeading title="Nhập sản phẩm" description="Nhập catalog, kiểm tra cấu hình và quản lý các sản phẩm niêm yết."><button className="btn-secondary" disabled={!!pending} onClick={()=>run("template",template)}><Download size={17}/>Tải CSV mẫu</button><Link className="btn-secondary" href="/admin/products">Sản phẩm đang bán</Link></AdminHeading>
    <AdminFeedback error={error||index.error} success={success}/>
    <div className="import-metrics">{[["Catalog nguồn",index.data?.offers||0],["Chờ kiểm tra",index.data?.review||0],["Sản phẩm đã niêm yết",index.data?.demos||0]].map(([label,value])=><div key={String(label)}><span>{label}</span><strong>{value}</strong></div>)}</div>
    <section className="import-panel"><h2>1. Chọn file và xem trước</h2><p>CSV UTF-8, đúng 28 cột, tối đa 8 MB / 2.000 dòng. Hệ thống giữ bản gốc, lọc mô tả và báo lỗi theo từng sản phẩm.</p><div className="import-upload"><label>File sản phẩm<input type="file" accept=".csv,text/csv" disabled={!!pending} onChange={event=>setFile(event.target.files?.[0])}/></label><button className="btn-primary" disabled={!file||!!pending} onClick={()=>run("upload",upload)}><FileUp size={18}/>{pending==="upload"?"Đang phân tích…":"Xem trước CSV"}</button></div></section>
    <div className="import-toolbar"><label>Lịch sử nhập<select disabled={!!pending} value={selected} onChange={event=>{reset();setSelected(event.target.value);setMode("batch");}}><option value="">Chọn một lô nhập</option>{index.data?.batches.map(item=><option key={item.id} value={item.id}>{item.file_name} · {dateTime(item.created_at)} · {statusLabel[item.status]}</option>)}</select></label><div className="import-tabs"><button className={mode==="batch"?"is-active":""} onClick={()=>{reset();setMode("batch");}}>Chi tiết lô nhập</button><button className={mode==="catalog"?"is-active":""} onClick={()=>{reset();setMode("catalog");}}>Catalog nguồn</button></div></div>
    {mode==="batch" && selected && <>
      {batchData.loading?<AdminLoading/>:batchData.error?<AdminFeedback error={batchData.error}/>:batch&&<>
        <section className="import-panel"><div className="import-section-title"><h2>2. Kiểm tra và nhập catalog</h2><span className="import-status">{statusLabel[batch.status]}</span></div><p>{batch.summary.total} dòng · {batch.summary.ready} đủ điều kiện · {batch.summary.review} cần kiểm tra · {batch.summary.invalid} có lỗi.</p><p className="import-hash">SHA-256: {batch.sha256}</p>
          {batch.status==="PREVIEW"?<><label className="import-check"><input type="checkbox" checked={confirm} onChange={e=>setConfirm(e.target.checked)}/>Tôi đã xem kết quả. Nhập các dòng hợp lệ và giữ riêng hàng chờ kiểm tra; dòng lỗi sẽ được bỏ qua.</label><button className="btn-primary" disabled={!confirm||!!pending||batch.summary.ready+batch.summary.review===0} onClick={()=>run("commit",commit)}>{pending==="commit"?"Đang nhập…":"Nhập catalog"}</button></>:<p>Đã lưu catalog. Nhập lại cùng file sẽ mở lô này; cập nhật nguồn không sửa các máy đã bán, đang giữ chỗ hoặc hồ sơ đơn hàng.</p>}
        </section>
        {batch.status==="COMMITTED"&&index.data?.demo_enabled&&<section className="import-panel"><h2>3. Niêm yết sản phẩm</h2><p>Chọn các sản phẩm đủ điều kiện để niêm yết. Hệ thống giữ liên kết nguồn và tránh tạo trùng sản phẩm.</p><label className="import-check"><input type="checkbox" checked={allDemos} onChange={e=>setAllDemos(e.target.checked)}/>Niêm yết tất cả dòng đủ điều kiện trong lô (hoặc đánh dấu từng dòng bên dưới).</label><button className="btn-secondary" disabled={!!pending||(!allDemos&&!chosen.length)} onClick={()=>run("demos",demos)}>{pending==="demos"?"Đang niêm yết…":`Niêm yết sản phẩm${!allDemos?` (${chosen.length} đã chọn)`:""}`}</button><Link className="store-text-link" href="/shop" target="_blank">Xem cửa hàng →</Link></section>}
      </>}
    </>}
    <form className="import-filters" onSubmit={e=>{e.preventDefault();setPage(1);setQuery(draft);}}><label><span>Tìm sản phẩm</span><input value={draft} onChange={e=>setDraft(e.target.value)} placeholder="Tên sản phẩm hoặc số dòng"/></label>{mode==="batch"&&<label>Trạng thái<select value={status} onChange={e=>{setStatus(e.target.value);setPage(1);}}><option value="">Tất cả</option><option value="READY">Đủ điều kiện</option><option value="REVIEW">Cần kiểm tra</option><option value="INVALID">Có lỗi</option></select></label>}<button className="btn-secondary"><Search size={17}/>Tìm</button></form>
    {mode==="batch"&&batchData.data?.rows&&<><div className="import-table-wrap"><table className="import-table"><thead><tr><th>Chọn / Dòng</th><th>Sản phẩm nguồn</th><th>Cấu hình</th><th>Giá & khả dụng</th><th>Kết quả</th></tr></thead><tbody>{batchData.data.rows.data.map(row=>{const d=row.normalized_data;const eligible=row.status==="READY"&&d.availability_source==="IN_STOCK"&&row.offer_id&&!row.demo_listing_id;return <tr key={row.id}><td>{batch?.status==="COMMITTED"&&eligible&&<input type="checkbox" aria-label={`Chọn dòng ${row.row_number}`} checked={chosen.includes(row.offer_id!)} onChange={()=>toggle(row.offer_id!)}/>}<strong>#{row.row_number}</strong></td><td><button className="import-text-button" onClick={()=>run("detail",async()=>setDetail(await apiRequest<Row>(`/admin/workspace/import-rows/${row.id}`)))}>{d.title||"Dòng không hợp lệ"}</button><span>{d.brand} · {d.category}</span>{d.source_url&&<a href={d.source_url} target="_blank" rel="noreferrer">Mở trang nguồn ↗</a>}</td><td><span>RAM: {d.ram_gb?`${d.ram_gb} GB`:"Chưa rõ"}</span><span>Bộ nhớ: {d.storage_gb?`${d.storage_gb} GB`:"Chưa rõ"}</span><span>{d.color||"Chưa rõ màu"}</span></td><td><strong>{d.price_vnd?money(d.price_vnd):"Chưa rõ giá"}</strong><span>{statusLabel[d.availability_source||""]}</span></td><td><span className={`import-status ${row.status==="READY"?"":"is-warning"}`}>{statusLabel[row.status]}</span><span>{row.issues.length} lưu ý</span>{row.demo_listing_id&&<Link href={`/products/${row.demo_listing_id}`} target="_blank">Xem sản phẩm →</Link>}</td></tr>;})}</tbody></table></div><Pagination page={batchData.data.rows} onChange={setPage}/></>}
    {mode==="catalog"&&(catalogData.loading?<AdminLoading/>:catalogData.error?<AdminFeedback error={catalogData.error}/>:catalogData.data&&<><div className="import-table-wrap"><table className="import-table"><thead><tr><th>Catalog nguồn</th><th>Giá tham khảo</th><th>Trạng thái</th><th>Sản phẩm niêm yết</th></tr></thead><tbody>{catalogData.data.data.map(item=><tr key={item.id}><td><strong>{item.title}</strong><span>{item.payload.brand} · {item.payload.category}</span><a href={item.payload.source_url} target="_blank" rel="noreferrer">Nguồn ↗</a></td><td>{money(item.payload.price_vnd||0)}</td><td><span>{statusLabel[item.availability]}</span><span>{item.needs_review?"Chờ kiểm tra thông tin":"Đã nhập catalog"}</span></td><td>{item.demo_listing_id?<Link href={`/products/${item.demo_listing_id}`} target="_blank">Mở sản phẩm →</Link>:"Chưa niêm yết"}</td></tr>)}</tbody></table></div><Pagination page={catalogData.data} onChange={setPage}/></>)}
    {!selected&&mode==="batch"&&<EmptyState title="Chưa chọn lô dữ liệu">Chọn CSV để xem trước, hoặc mở một lô trong lịch sử.</EmptyState>}
    {detail&&<Drawer title={`Dòng ${detail.row_number} · ${detail.normalized_data.title||"Dữ liệu nguồn"}`} close={()=>setDetail(undefined)}><h3>Kết quả kiểm tra</h3><ul>{detail.issues.map((issue,i)=><li key={i}><strong>{issue.code}</strong>: {issue.message}</li>)}</ul><h3>Mô tả sau làm sạch</h3><p className="import-description">{detail.normalized_data.description_text||"Chưa có mô tả phù hợp."}</p><h3>Dữ liệu chuẩn hóa</h3><pre className="import-json">{JSON.stringify(detail.normalized_data,null,2)}</pre><details><summary>Dữ liệu gốc trong CSV</summary><pre className="import-json">{JSON.stringify(detail.raw_data,null,2)}</pre></details></Drawer>}
  </>;
}
