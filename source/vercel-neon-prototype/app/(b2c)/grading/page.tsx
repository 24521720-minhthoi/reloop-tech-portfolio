"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { apiRequest } from "@/lib/api-client";
import { ShopNotice } from "@/components/shop-notice";

export default function GradingPage() {
  const [grades,setGrades]=useState<{code:string;label:string;description:string}[]>([]);
  const [error,setError]=useState<unknown>();
  useEffect(()=>{const controller=new AbortController();apiRequest<typeof grades>("/catalog/grading",{signal:controller.signal}).then(setGrades).catch(error=>{if(!controller.signal.aborted)setError(error);});return()=>controller.abort();},[]);
  return <main className="site-container discovery-page"><p className="store-kicker">HIỂU ĐÚNG TÌNH TRẠNG MÁY</p><h1>Phân hạng rõ ràng. Chọn đúng thiết bị.</h1><p className="discovery-lead">Một hệ thống phân hạng thống nhất từ danh sách sản phẩm, lựa chọn cấu hình đến hồ sơ thiết bị. Hạng ngoại hình và thông tin pin, chức năng được trình bày riêng để bạn dễ so sánh.</p><ShopNotice error={error} returnTo="/grading"/>{!grades.length&&!error&&<p role="status">Đang tải tiêu chuẩn phân hạng…</p>}<div className="discovery-card-grid">{grades.map(grade=><section className="discovery-panel" key={grade.code}><h2>{grade.label}</h2><p>{grade.description}</p></section>)}</div><section className="discovery-panel"><h2>Đọc hồ sơ trước khi chọn máy</h2><p>Ngoại hình, pin và chức năng là các phần riêng biệt. Mỗi sản phẩm có ghi chú về tình trạng, cấu hình và phụ kiện; kết quả kiểm tra được cập nhật cho từng hạng mục khi có thông tin.</p><p>Tên tình trạng dùng cách gọi quen thuộc tại Việt Nam: Như mới, Cũ đẹp, Trầy xước và Xước cấn. Các tên này mô tả ngoại hình; sức khỏe pin và lịch sử linh kiện được ghi riêng trong hồ sơ.</p><Link className="btn-primary mt-5" href="/shop">Chọn thiết bị</Link><Link className="btn-secondary mt-5 ml-3" href="/compare">So sánh sản phẩm</Link></section></main>;
}
