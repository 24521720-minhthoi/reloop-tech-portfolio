"use client";
import Link from "next/link";
import { RefreshCw } from "lucide-react";
export default function ErrorPage({reset}:{error:Error;reset:()=>void}){return <main className="site-container state-page"><RefreshCw size={38}/><h1>Trang cần được tải lại một chút.</h1><p>Thông tin giao dịch đã lưu vẫn ở tài khoản của bạn. Hãy thử tải lại nội dung.</p><div className="address-actions" style={{justifyContent:"center"}}><button className="btn-primary" onClick={reset}>Thử lại</button><Link href="/" className="btn-secondary">Về trang chủ</Link></div></main>;}
