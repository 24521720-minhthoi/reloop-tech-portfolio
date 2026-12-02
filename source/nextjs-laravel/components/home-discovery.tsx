"use client";
import Link from "next/link";
import {useEffect,useState} from "react";
import {apiRequest} from "@/lib/api-client";
import {getListings,Listing} from "@/lib/shop-api";
import {Article} from "./discovery/journal-library";
import {NewsletterSignup} from "./discovery/newsletter";
import {ProductGrid} from "./product-grid";
import {ShopNotice} from "./shop-notice";
import {HomeExperiences} from "./home-experiences";

export function HomeProducts(){
  const[items,setItems]=useState<Listing[]>([]),[loading,setLoading]=useState(true),[error,setError]=useState<unknown>(null);
  useEffect(()=>{let active=true;getListings().then(r=>{if(active)setItems(r.slice(0,4));}).catch(e=>{if(active)setError(e);}).finally(()=>{if(active)setLoading(false);});return()=>{active=false;};},[]);
  return <section className="site-container home-latest" id="home-latest"><div className="store-section-heading"><div><p className="store-kicker">MỖI CHIẾC MÁY, MỘT HỒ SƠ RIÊNG</p><h2>Mới lên kệ</h2></div><Link href="/shop">Khám phá cửa hàng →</Link></div><ShopNotice error={error} returnTo="/"/>{loading&&<p role="status">Đang tải thiết bị mới…</p>}{!loading&&!error&&!items.length&&<div className="home-empty"><p>Thiết bị sẽ xuất hiện khi hoàn tất kiểm định và được niêm yết.</p><Link href="/shop">Mở cửa hàng →</Link></div>}{!loading&&<ProductGrid products={items}/>}</section>;
}
export function HomeJournal(){
  const [articles,setArticles]=useState<Article[]>([]);
  useEffect(()=>{const controller=new AbortController();apiRequest<Article[]>("/advice/articles",{signal:controller.signal}).then(setArticles).catch(()=>{});return()=>controller.abort();},[]);
  return <section className="home-journal-band"><div className="site-container">
    <div className="store-section-heading"><div><p className="store-kicker">RELOOP JOURNAL</p><h2>Đọc trước khi chọn máy.</h2></div><Link href="/advice">Tất cả lời khuyên →</Link></div>
    <div className="home-story-grid">{articles.slice(0,3).map((item,index)=><Link className={`home-story ${index===0?"home-story-featured":""}`} key={item.id} href={`/advice/${item.slug}`}><img src={item.cover_image||"/images/journal/journal-inspection.jpg"} alt={item.cover_alt||"Ảnh bài viết về thiết bị"} width={800} height={500} loading="lazy"/><div><small>{item.category} · {Math.max(1,Math.ceil(item.body.split(/\s+/).length/220))} phút đọc</small><h3>{item.title}</h3>{index===0&&<p>{item.summary}</p>}<span>Đọc hướng dẫn →</span></div></Link>)}</div>
    {!articles.length&&<div className="home-journal-empty"><h3>Hiểu tình trạng trước khi chọn mua</h3><p>Đọc hướng dẫn kiểm tra máy, bảo vệ dữ liệu và lựa chọn theo nhu cầu.</p><Link className="btn-secondary" href="/advice">Khám phá ReLoop Journal →</Link></div>}
    <HomeExperiences/><NewsletterSignup/>
  </div></section>;
}
