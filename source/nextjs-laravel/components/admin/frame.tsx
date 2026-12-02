"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { BarChart3, Boxes, ChevronRight, ClipboardCheck, ExternalLink, LayoutDashboard, LogOut, Menu, MessageSquare, Package, RotateCcw, Search, Settings, ShieldAlert, ShoppingBag, Star, Users, Wallet, X } from "lucide-react";
import { apiRequest, getAccessToken, loginUrl, logout } from "@/lib/api-client";
import { AdminUser } from "@/lib/admin-api";
import { Brand } from "../brand";
import { AdminLoading, AdminFeedback } from "./ui";

const links = [
  { href: "/admin/assistant", label: "Trợ lý AI & chất lượng", icon: MessageSquare },
  { href: "/admin/articles", label: "Bài viết tư vấn", icon: ClipboardCheck },
  { href: "/admin/advice", label: "Tin nhắn tư vấn", icon: MessageSquare },
  { href: "/operations/advice", label: "Tư vấn khách hàng", icon: MessageSquare, inspectorOnly: true },
  { href: "/admin", label: "Tổng quan", icon: LayoutDashboard, section: "CỬA HÀNG" },
  { href: "/admin/orders", label: "Đơn hàng", icon: ShoppingBag },
  { href: "/admin/payments", label: "Thanh toán & đối soát", icon: Wallet },
  { href: "/admin/products", label: "Sản phẩm", icon: Package },
  { href: "/admin/imports", label: "Nhập sản phẩm CSV", icon: ClipboardCheck },
  { href: "/admin/inventory", label: "Kho thiết bị", icon: Boxes },
  { href: "/admin/customers", label: "Khách hàng & nhân sự", icon: Users },
  { href: "/operations/trade-in", label: "Thu mua & kiểm định", icon: ClipboardCheck, section: "VẬN HÀNH" },
  { href: "/admin/payouts", label: "Chi trả thu mua", icon: Wallet },
  { href: "/admin/returns", label: "Trả hàng & hoàn tiền", icon: RotateCcw },
  { href: "/admin/disputes", label: "Hỗ trợ & Khiếu nại", icon: ShieldAlert },
  { href: "/operations/disputes", label: "Hồ sơ cần phối hợp", icon: MessageSquare, inspectorOnly: true },
  { href: "/admin/reviews", label: "Đánh giá sản phẩm", icon: Star },
  { href: "/admin/reports", label: "Báo cáo kinh doanh", icon: BarChart3, section: "QUẢN LÝ" },
  { href: "/admin/settings", label: "Cài đặt cửa hàng", icon: Settings },
];

export function AdminFrame({ children }: { children: React.ReactNode }) {
  const pathname = usePathname(); const router = useRouter();
  const [user, setUser] = useState<AdminUser>(); const [error, setError] = useState<unknown>(null); const [loading, setLoading] = useState(true); const [menu, setMenu] = useState(false); const [leaving, setLeaving] = useState(false);
  useEffect(() => {
    const controller = new AbortController();
    if (!getAccessToken()) { router.replace(loginUrl(pathname)); return; }
    apiRequest<AdminUser>("/auth/profile", { signal: controller.signal }).then(user => { if (!controller.signal.aborted) setUser(user); }).catch(error => { if (!controller.signal.aborted) setError(error); }).finally(() => { if (!controller.signal.aborted) setLoading(false); });
    return () => controller.abort();
  }, [router]);
  useEffect(() => { setMenu(false); }, [pathname]);
  useEffect(() => {
    const sessionChanged = () => { if (!getAccessToken()) router.replace(loginUrl(pathname)); };
    window.addEventListener("reloop:auth", sessionChanged);
    return () => window.removeEventListener("reloop:auth", sessionChanged);
  }, [pathname, router]);
  useEffect(() => {
    const close = (event: KeyboardEvent) => { if (event.key === "Escape") setMenu(false); };
    window.addEventListener("keydown", close); return () => window.removeEventListener("keydown", close);
  }, []);
  // Auth profile returns role codes; customer administration returns role records.
  const roleCodes = (user?.roles || []).map(role => typeof role === "string" ? role : role.role_code);
  const admin = roleCodes.includes("ADMIN"); const inspector = roleCodes.includes("INSPECTOR");
  const permitted = admin || (inspector && pathname.startsWith("/operations/"));
  const activeLink = (href: string) => href === "/admin" ? pathname === href : pathname.startsWith(href) || (href === "/admin/products" && pathname === "/admin/models");
  const current = links.find(link => activeLink(link.href));
  if (loading) return <div className="admin-gate"><Brand /><AdminLoading /></div>;
  if (error || !permitted) return <main className="admin-gate"><Brand /><h1>Không thể mở khu vực quản trị</h1><AdminFeedback error={error} /><p>{!error && "Tài khoản này chưa được cấp quyền truy cập khu vực quản trị."}</p><Link className="btn-secondary" href="/">Về cửa hàng</Link><Link className="store-text-link" href={loginUrl(pathname)}>Đăng nhập tài khoản khác</Link></main>;
  return <div className="admin-shell">
    {menu && <button className="admin-nav-backdrop" aria-label="Đóng menu" onClick={() => setMenu(false)} />}
    <aside className={`admin-sidebar ${menu ? "is-open" : ""}`}>
      <div className="admin-sidebar-brand"><Brand /><button className="admin-close-menu" aria-label="Đóng menu" onClick={() => setMenu(false)}><X size={20} /></button></div>
      <div className="admin-workspace-name"><span className="admin-workspace-mark">R</span><div><strong>ReLoop Workspace</strong><span>{admin ? "Quản trị cửa hàng" : "Kiểm định & giao nhận"}</span></div></div>
      <nav aria-label="Điều hướng quản trị">{links.filter(link => admin ? !link.inspectorOnly : link.href.startsWith("/operations/")).map(link => {
        const active = activeLink(link.href);
        return <div key={link.href}>{link.section && <p className="admin-nav-section">{link.section}</p>}<Link href={link.href} className={active ? "is-active" : ""} aria-current={active ? "page" : undefined}><link.icon size={18} strokeWidth={1.7} />{link.label}{active && <ChevronRight size={14} className="ml-auto" />}</Link></div>;
      })}</nav>
      <div className="admin-sidebar-bottom"><Link href="/?preview=1" target="_blank" rel="noopener noreferrer"><ExternalLink size={17} />Xem cửa hàng</Link><p>ReLoop Tech · Trung tâm vận hành</p></div>
    </aside>
    <div className="admin-workspace">
      <header className="admin-topbar"><div className="admin-topbar-breadcrumb"><button className="admin-open-menu" aria-label="Mở menu quản trị" onClick={() => setMenu(true)}><Menu size={23} /></button><span>Quản trị</span><ChevronRight size={14} /><strong>{current?.label || "Chi tiết"}</strong></div><form action="/admin/orders" method="get" className="admin-global-search"><Search size={17} /><input aria-label="Tìm đơn hàng hoặc khách hàng" name="q" placeholder="Tìm đơn hàng, tên hoặc email…" /><button>Tìm</button></form><div className="admin-topbar-account"><span className="admin-avatar">{user?.full_name?.slice(0, 1).toUpperCase()}</span><div><strong>{user?.full_name}</strong><span>{admin ? "Quản trị viên" : "Kiểm định viên"}</span></div><button title="Đăng xuất" aria-label="Đăng xuất quản trị" disabled={leaving} onClick={async () => { setLeaving(true); try { await logout(); router.replace("/login"); } catch (error) { setError(error); setLeaving(false); } }}><LogOut size={18} /></button></div></header>
      <div className="admin-content">{children}</div>
      <footer className="admin-workspace-footer"><span>ReLoop Tech · Quản lý thiết bị trong từng vòng sử dụng</span><span>{new Date().getFullYear()}</span></footer>
    </div>
  </div>;
}
