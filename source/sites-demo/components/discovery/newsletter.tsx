"use client";
import Link from "next/link";
import { FormEvent, useEffect, useState } from "react";
import { apiRequest } from "@/lib/api-client";
export const journalSections: Record<string,string> = {phones:"Điện thoại",computing:"Laptop & máy tính bảng","buy-sell":"Mua bán an toàn",reloop:"Bên trong ReLoop"};

export function NewsletterSignup({initialEmail=""}:{initialEmail?:string}){
  const[email,setEmail]=useState(initialEmail);
  useEffect(()=>{if(initialEmail)setEmail(initialEmail);},[initialEmail]);
  const[pending,setPending]=useState(false),[message,setMessage]=useState(""),[error,setError]=useState(""),[preview,setPreview]=useState("");
  async function submit(e:FormEvent<HTMLFormElement>){e.preventDefault();if(pending)return;const f=new FormData(e.currentTarget);setPending(true);setError("");setMessage("");try{const r=await apiRequest<{message:string;preview_url?:string}>("/newsletter/subscribe",{method:"POST",body:JSON.stringify({email:f.get("email"),topics:f.getAll("topics"),consent:f.get("consent")==="on"})});setMessage(r.message);setPreview(r.preview_url||"");}catch(e){setError(e instanceof Error?e.message:"Không gửi được đăng ký.");}finally{setPending(false);}}
  return <section className="journal-newsletter" id="journal-newsletter"><p className="store-kicker">BẢN TIN RELOOP JOURNAL</p><h2>Hiểu công nghệ. Chọn máy tự tin.</h2><p>Đăng ký nhận bài hướng dẫn theo chủ đề bạn quan tâm. Bạn có thể hủy bất cứ lúc nào.</p><form onSubmit={submit}><label>Email của bạn<input type="email" name="email" value={email} onChange={e=>setEmail(e.target.value)} required maxLength={254} autoComplete="email" placeholder="ban@example.com"/></label><fieldset><legend>Bạn muốn đọc về điều gì?</legend>{Object.entries(journalSections).map(([key,name])=><label className="journal-check" key={key}><input name="topics" type="checkbox" value={key} defaultChecked={key==="phones"}/>{name}</label>)}</fieldset><label className="journal-check"><input name="consent" type="checkbox" required/>Tôi đồng ý nhận email kiến thức từ ReLoop. Địa chỉ này chỉ được kích hoạt sau khi tôi xác nhận qua email.</label><button disabled={pending} className="btn-primary">{pending?"Đang gửi…":"Đăng ký nhận bài"}</button></form>{message&&<p role="status">{message}</p>}{error&&<p role="alert">{error}</p>}{preview&&<p className="discovery-small">Hộp thư demo: <a href={preview} target="_blank" rel="noreferrer">Mở thư xác nhận ↗</a>. Thư chỉ hiển thị trên website, không gửi email thật.</p>}</section>;
}

export function NewsletterAction({action}:{action:"confirm"|"unsubscribe"}){
  const[token,setToken]=useState(""),[pending,setPending]=useState(false),[done,setDone]=useState(false),[error,setError]=useState("");
  useEffect(()=>{setToken(new URLSearchParams(location.search).get("token")||"");},[]);
  async function submit(){if(pending)return;setPending(true);setError("");try{await apiRequest(`/newsletter/${action}`,{method:"POST",body:JSON.stringify({token})});setDone(true);}catch(e){setError(e instanceof Error?e.message:"Không xử lý được liên kết.");}finally{setPending(false);}}
  const confirming=action==="confirm";
  return <main className="site-container discovery-page"><section className="journal-action"><p className="store-kicker">RELOOP JOURNAL</p><h1>{done?(confirming?"Bạn đã đăng ký thành công":"Đã hủy đăng ký"):(confirming?"Xác nhận đăng ký nhận bài":"Hủy đăng ký nhận bài")}</h1><p>{done?(confirming?"Cảm ơn bạn đã xác nhận. ReLoop đã ghi nhận các chủ đề bạn chọn.":"ReLoop đã ngừng đăng ký nhận bản tin của địa chỉ này."):(confirming?"Bấm nút bên dưới để xác nhận bạn muốn nhận email từ ReLoop.":"Bấm xác nhận để ngừng nhận bản tin. Tài khoản mua hàng của bạn vẫn sử dụng bình thường.")}</p>{!done&&<button className="btn-primary" onClick={submit} disabled={pending||!/^[a-f0-9]{64}$/.test(token)}>{pending?"Đang xử lý…":confirming?"Xác nhận đăng ký":"Xác nhận hủy đăng ký"}</button>}{!token&&<p>Liên kết thiếu mã xác nhận. Hãy mở đầy đủ liên kết trong email.</p>}{error&&<p role="alert">{error}</p>}<Link href="/advice">← Về Lời khuyên & kiến thức</Link></section></main>;
}
