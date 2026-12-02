"use client";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { getAccessToken, loginUrl } from "@/lib/api-client";

export function CustomerGate({ children }: { children: React.ReactNode }) {
  const pathname = usePathname(); const router = useRouter(); const [ready, setReady] = useState(false);
  useEffect(() => { if (!getAccessToken()) router.replace(loginUrl(pathname)); else setReady(true); }, [pathname, router]);
  return ready ? <>{children}</> : <p className="site-container py-12" role="status">Đang kiểm tra tài khoản…</p>;
}
export function CustomerNav() {
  const pathname = usePathname();
  return <nav className="customer-support-nav" aria-label="Tài khoản khách hàng">{[["/account", "Hồ sơ"], ["/wishlist", "Yêu thích"], ["/orders", "Đơn hàng"], ["/reviews", "Đánh giá của tôi"], ["/support/cases", "Hỗ trợ & Khiếu nại"], ["/wallet", "Điểm học tập"], ["/vouchers", "Kho voucher"]].map(([href, label]) => <Link key={href} href={href} aria-current={pathname.startsWith(href) ? "page" : undefined}>{label}</Link>)}<Link href="/learn">Học & nhận điểm</Link><Link href="/help/chat">Tin nhắn tư vấn</Link></nav>;
}
