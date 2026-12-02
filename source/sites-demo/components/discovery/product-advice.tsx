"use client";
import Link from "next/link";
import { FormEvent, Fragment, useEffect, useState } from "react";
import { MessageSquare, Phone, Scale, ShieldCheck } from "lucide-react";
import { apiRequest } from "@/lib/api-client";
import { getListings, Listing, money } from "@/lib/shop-api";
import { deviceType } from "../device-art";
import { ProductGrid } from "../product-grid";
import { ShopNotice } from "../shop-notice";

export function HelpCard({ listingId }: { listingId?: string }) {
  const [phone, setPhone] = useState("");
  useEffect(() => { let active=true; apiRequest<{support_phone?: string}>("/store/settings").then(data=>{if(active)setPhone(data?.support_phone||"");}).catch(()=>{}); return()=>{active=false;}; },[]);
  return <section className="discovery-help"><h2>Bạn cần tư vấn?</h2><p>Hỏi về tình trạng, pin, phụ kiện hoặc chọn máy phù hợp với ngân sách.</p><Link href={`/help/chat${listingId ? `?listing=${listingId}` : ""}`}><MessageSquare size={19}/>Nhắn nhân viên ReLoop</Link>{phone ? <a href={`tel:${phone.replace(/[^+0-9]/g,"")}`}><Phone size={19}/>Gọi {phone}</a> : <p className="discovery-small"><Phone size={16}/>Hotline chưa được cửa hàng công bố. Bạn có thể gửi tin nhắn.</p>}<small>Nhân viên trả lời khi tiếp nhận; trạng thái kết nối không đồng nghĩa đang có người trực.</small></section>;
}
export function CompareButton({ id }: { id: string }) {
  const [notice,setNotice]=useState("");
  return <div className="compare-action"><button type="button" className="btn-secondary" onClick={()=>{try{let ids:string[]=JSON.parse(localStorage.getItem("reloop:compare")||"[]");if(!Array.isArray(ids))ids=[];if(ids.includes(id)){setNotice("Máy đã có trong danh sách so sánh.");return;}if(ids.length>=3){setNotice("Tối đa 3 máy. Hãy bỏ một máy ở trang so sánh.");return;}localStorage.setItem("reloop:compare",JSON.stringify([...ids,id]));setNotice("Đã thêm máy. Mở so sánh và chọn thêm một máy để xem chênh lệch giá, bộ nhớ và tình trạng.");}catch{setNotice("Không lưu được danh sách. Hãy mở trang so sánh.");}}}><Scale size={17}/>Thêm vào so sánh</button><Link href={`/compare?add=${id}`}>Chọn máy khác & xem so sánh →</Link>{notice&&<p role="status">{notice}</p>}</div>;
}
export function ProductOptions({ listing }: { listing: Listing }) {
  const [products,setProducts]=useState<Listing[]>([]);
  useEffect(()=>{let active=true;getListings().then(data=>{if(active)setProducts(Array.isArray(data)?data:[]);}).catch(()=>{});return()=>{active=false;};},[listing.listing_id]);
  const same=products.filter(item=>item.listing_id!==listing.listing_id&&(listing.model_id ? item.model_id===listing.model_id : item.device_unit?.product_model?.model_name===listing.device_unit?.product_model?.model_name));
  const order=["GRADE_A_PLUS","GRADE_A","GRADE_B","GRADE_C","UNKNOWN"];
  const groups=Object.entries([listing,...same].reduce<Record<string,Listing[]>>((acc,item)=>{(acc[item.grade_code]??=[]).push(item);return acc;},{})).sort(([a],[b])=>order.indexOf(a)-order.indexOf(b));
  return <section className="gear-selector"><div><h2>Chọn tình trạng & cấu hình</h2><Link href="/grading"><ShieldCheck size={16}/>Cách ReLoop phân hạng</Link></div><p>Chọn ngoại hình, bộ nhớ và màu phù hợp. Xem hồ sơ từng máy để biết pin, linh kiện và phụ kiện.</p>{groups.map(([grade,items])=><Fragment key={grade}>{groups.length>1&&<h3 className="gear-grade-heading">{items[0].grade_label_vn}<small>{items.length} lựa chọn</small></h3>}{items.sort((a,b)=>Number(a.price)-Number(b.price)).map(item=><Link key={item.listing_id} className={item.listing_id===listing.listing_id?"selected":""} href={`/products/${item.listing_id}`} aria-current={item.listing_id===listing.listing_id?"true":undefined}><strong>{item.grade_label_vn}</strong><span>{item.title}<small>{[item.specs?.storage_gb?`${item.specs.storage_gb} GB`:null,item.specs?.color,item.accessories].filter(Boolean).join(" · ")||"Xem chi tiết sản phẩm"}</small></span><b>{money(item.price)}<small>{item.status==="ACTIVE"?"Còn hàng":"Đang giữ chỗ"}</small></b></Link>)}</Fragment>)}</section>;
}
export function Recommendations({ listing, exclude=[] }: { listing?: Listing; exclude?: string[] }) {
  const [products,setProducts]=useState<Listing[]>([]); const [error,setError]=useState<unknown>(null);
  const key=exclude.join(",");
  useEffect(()=>{let active=true;getListings().then(data=>{if(active)setProducts(Array.isArray(data)?data:[]);}).catch(error=>{if(active)setError(error);});return()=>{active=false;};},[listing?.listing_id,key]);
  const items=products.filter(item=>item.listing_id!==listing?.listing_id&&!exclude.includes(item.listing_id)&&(listing?deviceType(item.title)===deviceType(listing.title):true)).sort((a,b)=>listing?Math.abs(Number(a.price)-Number(listing.price))-Math.abs(Number(b.price)-Number(listing.price)):0).slice(0,4);
  return <section className="discovery-recommendations"><div className="store-section-heading"><h2>{listing?"Lựa chọn khác cùng nhu cầu":"Khám phá thêm thiết bị"}</h2><Link href="/buying-guide">Giúp tôi chọn máy →</Link></div><p className="discovery-small">{listing?"Gợi ý theo danh mục và khoảng giá đang niêm yết; không phải thống kê khách đã mua.":"Các máy hiện đang bán, ngoài sản phẩm đã chọn trong giỏ."}</p><ShopNotice error={error} returnTo="/"/>{items.length>0?<ProductGrid products={items}/>:!error&&<p>Chưa có lựa chọn phù hợp đang bán. <Link href="/advice">Đọc hướng dẫn chọn máy</Link>.</p>}</section>;
}
type Evidence={answer:string;notice:string;sources:{title:string;text:string;url:string;version:string}[]};
export function PassportLookup({ id }: { id:string }) {
  const [question,setQuestion]=useState("");const [data,setData]=useState<Evidence>();const [error,setError]=useState<unknown>(null);const [pending,setPending]=useState(false);
  async function submit(event:FormEvent){event.preventDefault();if(pending)return;setPending(true);setError(null);try{setData(await apiRequest<Evidence>(`/catalog/listings/${id}/assistant`,{method:"POST",body:JSON.stringify({question})}));}catch(error){setError(error);}finally{setPending(false);}}
  return <section className="discovery-panel passport-lookup"><h2>Hỏi hồ sơ & kiến thức về máy</h2><p>Tra cứu thông tin đã công bố, có trích nguồn. Câu trả lời từ nhân viên nằm ở mục tư vấn riêng.</p><form onSubmit={submit}><label>Câu hỏi của bạn<input required minLength={3} maxLength={600} placeholder="Ví dụ: Pin và linh kiện của máy này thế nào?" value={question} onChange={e=>setQuestion(e.target.value)}/></label><button className="btn-primary" disabled={pending}>{pending?"Đang tra cứu…":"Tra cứu có nguồn"}</button></form><ShopNotice error={error} returnTo={`/products/${id}`}/>{data&&<div aria-live="polite"><p><strong>{data.answer}</strong></p>{data.sources.map((source,index)=><blockquote key={index}><p>{source.text}</p><a href={source.url}>{source.title} →</a><small>Phiên bản: {source.version}</small></blockquote>)}<p className="discovery-small">{data.notice}</p></div>}</section>;
}
