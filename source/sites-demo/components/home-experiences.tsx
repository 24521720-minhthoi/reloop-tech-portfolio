"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { BadgeCheck, ChevronLeft, ChevronRight, MessageSquare, Star } from "lucide-react";
import { apiRequest } from "@/lib/api-client";

type Feedback = { review_id: string; rating: number; title: string; body: string; customer_name: string; verified_purchase: boolean; product_name: string; listing_id?: string; product_url?: string; created_at: string; origin?: string };
type Highlights = { reviews: Feedback[]; summary: { total: number; average: number } };
type Showcase = { enabled: boolean; origin?: string; reviews: Feedback[]; summary: Highlights["summary"] | null };
const emptyReviews: Feedback[] = [];
const palette = ["blue", "peach", "mint", "purple"];
function Stars({rating}:{rating:number}) {return <span className="home-feedback-stars" aria-label={`${rating} trên 5 sao`}>{[1,2,3,4,5].map(value=><Star size={16} key={value} fill={value<=Math.round(rating)?"currentColor":"none"}/>)}</span>;}

export function HomeExperiences() {
  const [highlights,setHighlights]=useState<Highlights>();
  const [showcase,setShowcase]=useState<Showcase>();
  const [loading,setLoading]=useState(true);
  const [canPrevious,setCanPrevious]=useState(false);
  const [canNext,setCanNext]=useState(false);
  const rail=useRef<HTMLDivElement>(null);
  useEffect(()=>{
    const controller=new AbortController();
    Promise.allSettled([
      apiRequest<Highlights>("/reviews/highlights",{signal:controller.signal}).then(setHighlights),
      apiRequest<Showcase>("/reviews/showcase",{signal:controller.signal}).then(setShowcase),
    ]).finally(()=>{if(!controller.signal.aborted)setLoading(false);});
    return()=>controller.abort();
  },[]);
  const actual=Boolean(highlights?.reviews.length);
  const reviews=actual?highlights!.reviews:showcase?.enabled?showcase.reviews:emptyReviews;
  const summary=actual?highlights!.summary:showcase?.enabled?showcase.summary:null;
  useEffect(()=>{
    const element=rail.current;if(!element)return;
    const update=()=>{setCanPrevious(element.scrollLeft>3);setCanNext(element.scrollLeft+element.clientWidth<element.scrollWidth-3);};
    update();element.addEventListener("scroll",update,{passive:true});
    const observer=new ResizeObserver(update);observer.observe(element);
    return()=>{element.removeEventListener("scroll",update);observer.disconnect();};
  },[reviews,loading]);
  function move(direction:number){const element=rail.current;if(!element)return;element.scrollBy({left:direction*(element.clientWidth+20),behavior:"smooth"});}
  if(!loading&&!reviews.length)return <section className="home-reviews home-community"><div className="store-section-heading"><h2>Chia sẻ trải nghiệm cùng ReLoop</h2></div><p className="home-community-lead">Bạn đã nhận máy? Viết đánh giá để giúp người tiếp theo chọn thiết bị phù hợp hơn.</p><Link className="btn-secondary" href="/reviews">Viết đánh giá →</Link></section>;
  return <section className="home-reviews home-community home-feedback" aria-label="Chia sẻ trải nghiệm">
    <div className="home-feedback-heading"><div><p className="store-kicker">GÓC ĐÁNH GIÁ RELOOP</p><h2>{actual?"Trải nghiệm từ người mua":"Điều người dùng chia sẻ."}</h2><p>Từ việc chọn máy đến trải nghiệm sử dụng, mỗi chia sẻ là một góc nhìn.</p></div><div className="home-feedback-navigation"><button type="button" aria-label="Đánh giá trước" disabled={!canPrevious} onClick={()=>move(-1)}><ChevronLeft size={22}/></button><button type="button" aria-label="Đánh giá tiếp theo" disabled={!canNext} onClick={()=>move(1)}><ChevronRight size={22}/></button></div></div>
    {loading?<p role="status" className="home-community-lead">Đang tải chia sẻ…</p>:<>
      {summary&&<div className="home-feedback-summary"><strong>{summary.average.toLocaleString("vi-VN",{minimumFractionDigits:1,maximumFractionDigits:1})}<span>/5</span></strong><div><Stars rating={summary.average}/><p>{summary.total} {actual?"đánh giá đã duyệt":"chia sẻ"}</p></div><Link href="/reviews"><MessageSquare size={17}/>Viết chia sẻ của bạn <ChevronRight size={15}/></Link></div>}
      <div ref={rail} className="home-feedback-rail" role="region" aria-label="Danh sách chia sẻ" tabIndex={0}>{reviews.map((review,index)=>{
        const initials=review.customer_name.trim().split(/\s+/).slice(-2).map(word=>word[0]).join("");
        const target=review.product_url||(review.listing_id?`/products/${review.listing_id}`:"/shop");
        return <article key={review.review_id} className="home-feedback-card" data-verified-purchase={review.verified_purchase?"true":"false"}><header><span className={`home-feedback-avatar is-${palette[index%palette.length]}`} aria-hidden="true">{initials}</span><div><strong>{review.customer_name}</strong><time dateTime={review.created_at}>{new Date(review.created_at).toLocaleDateString("vi-VN")}</time></div></header><Stars rating={review.rating}/><h3>{review.title}</h3><p className="home-feedback-body">{review.body}</p><footer>{review.verified_purchase&&<span className="home-feedback-verified"><BadgeCheck size={14}/>Đã mua hàng tại ReLoop</span>}<Link href={target}>{review.product_name}<ChevronRight size={14}/></Link></footer></article>;
      })}</div>
      <div className="home-feedback-footer"><p>Có điều muốn hỏi trước khi chọn máy?</p><Link href="/help/chat">Nhắn nhân viên ReLoop →</Link><Link href="/reviews">Chia sẻ sau khi nhận máy →</Link></div>
    </>}
  </section>;
}
