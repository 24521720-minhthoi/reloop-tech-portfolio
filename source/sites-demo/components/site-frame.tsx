"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, useTransition } from "react";
import { ChevronDown, ChevronRight, Search, ShoppingCart, UserRound } from "lucide-react";
import { getAccessToken, logout } from "@/lib/api-client";
import { getCart } from "@/lib/shop-api";
import { Brand } from "./brand";
import {StoreMegaMenu} from "./store-mega-menu";
import {AssistantWidget} from "./assistant-chat";
import { ShopNotice } from "./shop-notice";
import { AdminFrame } from "./admin/frame";
import { isStaff, staffHome } from "@/lib/access";


function closeMenus() {
  document.querySelectorAll("header details[open]").forEach(element => element.removeAttribute("open"));
}

function openSingleMenu(event: React.MouseEvent<HTMLElement>) {
  const current = event.currentTarget.closest("details");
  document.querySelectorAll<HTMLDetailsElement>("header details[open]").forEach(menu => { if (menu !== current) menu.open = false; });
}

export function SiteFrame({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [signedIn, setSignedIn] = useState(false);
  const [roles, setRoles] = useState<string[]>([]);
  const [cartCount, setCartCount] = useState<number | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loggingOut, setLoggingOut] = useState(false);
  const [searching, startSearch] = useTransition();

  useEffect(() => {
    let active = true;
    const refresh = () => {
      const token = getAccessToken();
      let currentRoles: string[] = [];
      try { currentRoles = JSON.parse(localStorage.getItem("reloop_user") || "{}").roles || []; } catch {}
      setSignedIn(Boolean(token));
      setRoles(currentRoles);
      if (token && isStaff(currentRoles) && (/^\/(cart|checkout|orders|returns|trade-in|reviews|wallet|vouchers)(\/|$)/.test(pathname) || pathname.startsWith("/support/cases"))) router.replace(staffHome(currentRoles));
      if (!token || isStaff(currentRoles) || !currentRoles.includes("BUYER")) { setCartCount(0); return; }
      getCart().then(cart => { if (active && token === getAccessToken()) setCartCount(cart.items.length); }).catch(() => { if (active) setCartCount(null); });
    };
    const escape = (event: KeyboardEvent) => {
      if (event.key !== "Escape") return;
      const current = document.querySelector<HTMLDetailsElement>("header details[open]");
      closeMenus(); current?.querySelector<HTMLElement>("summary")?.focus();
    };
    const outside = (event: PointerEvent) => {
      document.querySelectorAll<HTMLDetailsElement>("header details[open]").forEach(menu => { if (!menu.contains(event.target as Node)) menu.open = false; });
    };
    refresh();
    closeMenus();
    window.addEventListener("reloop:auth", refresh);
    window.addEventListener("reloop:cart", refresh);
    window.addEventListener("keydown", escape);
    document.addEventListener("pointerdown", outside);
    return () => {
      active = false;
      window.removeEventListener("reloop:auth", refresh);
      window.removeEventListener("reloop:cart", refresh);
      window.removeEventListener("keydown", escape);
      document.removeEventListener("pointerdown", outside);
    };
  }, [pathname, router]);

  if (["/login", "/register"].includes(pathname)) return <>{children}</>;
  if (pathname.startsWith("/admin") || pathname.startsWith("/operations/")) return <AdminFrame>{children}</AdminFrame>;
  const isBuyer = roles.includes("BUYER");
  const staff = isStaff(roles);

  return <div className="retail-site flex min-h-screen flex-col">
    <a className="skip-link" href="#main-content">Chuyển đến nội dung chính</a>
    <div className="store-utility"><div className="site-container"><p>MUA · BÁN · THU ĐỔI THIẾT BỊ CÔNG NGHỆ</p><div><Link href="/trade-in/requests">Theo dõi thu mua</Link><Link href="/returns">Trả hàng / Hoàn tiền</Link><Link href="/support">Trợ giúp</Link></div></div></div>
    <header className="store-header" onClickCapture={event => { if ((event.target as HTMLElement).closest("a")) closeMenus(); }}>
      <div className="site-container store-header-main">
        <Brand />
        <nav className="primary-navigation" aria-label="Điều hướng chính"><Link href="/" aria-current={pathname==="/"?"page":undefined}>Trang chủ</Link><StoreMegaMenu active={pathname.startsWith("/shop")||pathname==="/search"} onSummaryClick={openSingleMenu}/><details className="primary-submenu"><summary onClick={openSingleMenu}>Thu mua<ChevronDown size={13}/></summary><div><Link href="/trade-in">Nhận báo giá thu mua</Link><Link href="/trade-in/requests">Theo dõi yêu cầu đã gửi</Link><Link href="/advice/chuan-bi-ban-may">Chuẩn bị & đóng gói thiết bị</Link><Link href="/advice/gia-thu-mua-duoc-tinh-the-nao">Giá sơ bộ được tính thế nào?</Link></div></details><Link href="/advice" aria-current={pathname.startsWith("/advice")?"page":undefined}>Lời khuyên</Link><details className="primary-submenu"><summary onClick={openSingleMenu}>Hỗ trợ<ChevronDown size={13}/></summary><div><Link href="/help/assistant">Trợ lý tư vấn & hỗ trợ</Link><Link href="/help/chat">Nhắn nhân viên tư vấn</Link><Link href="/support">Trung tâm trợ giúp</Link><Link href="/orders">Đơn hàng của tôi</Link><Link href="/returns">Trả hàng / Hoàn tiền</Link><Link href="/support/cases">Hỗ trợ & Khiếu nại</Link><Link href="/learn">Học & nhận điểm</Link></div></details></nav>
        <form action="/shop" method="get" role="search" className="store-search" onSubmit={event => {
          event.preventDefault(); const query = String(new FormData(event.currentTarget).get("q") || "").trim();
          if (!query) { document.getElementById("site-search")?.focus(); return; }
          closeMenus(); startSearch(() => router.push(`/shop?q=${encodeURIComponent(query)}`));
        }}><label htmlFor="site-search" className="sr-only">Tìm thiết bị</label><input id="site-search" name="q" type="search" required maxLength={120} placeholder="Tìm sản phẩm, thương hiệu hoặc model" /><button type="submit" disabled={searching} aria-label={searching ? "Đang tìm kiếm" : "Tìm kiếm"}>{searching ? <span aria-hidden="true">…</span> : <Search size={19} />}</button></form>
        <div className="store-header-actions">
          {signedIn ? <details className="store-account"><summary aria-label="Tài khoản của tôi" onClick={openSingleMenu}><UserRound size={20} /><span>Tài khoản</span><ChevronDown size={12} /></summary><div className="store-account-menu">
            <Link href="/account" className="menu-link">Hồ sơ & sổ địa chỉ</Link><Link href="/wishlist" className="menu-link">Thiết bị yêu thích</Link>
            {isBuyer && !staff && <><Link href="/orders" className="menu-link">Đơn mua của tôi</Link><Link href="/compare" className="menu-link">So sánh thiết bị</Link><Link href="/help/chat" className="menu-link">Tin nhắn tư vấn</Link><Link href="/learn" className="menu-link">Kiến thức & quà tặng</Link><Link href="/trade-in/requests" className="menu-link">Yêu cầu thu mua</Link><Link href="/returns" className="menu-link">Trả hàng / Hoàn tiền</Link><Link href="/reviews" className="menu-link">Đánh giá của tôi</Link><Link href="/support/cases" className="menu-link">Hỗ trợ & Khiếu nại</Link><Link href="/vouchers" className="menu-link">Kho voucher</Link><Link href="/wallet" className="menu-link">Điểm học tập</Link></>}
            {roles.includes("ADMIN") && <Link href="/admin" className="menu-link">Trung tâm quản trị</Link>}
            {roles.some(role => ["ADMIN", "INSPECTOR"].includes(role)) && <Link href="/operations/trade-in" className="menu-link">Vận hành thu mua</Link>}
            <button disabled={loggingOut} className="menu-link w-full text-left" onClick={async () => { setError(null); setLoggingOut(true); try { await logout(); } catch (error) { setError(error); } finally { setLoggingOut(false); } }}>{loggingOut ? "Đang đăng xuất…" : "Đăng xuất"}</button>
          </div></details> : <div className="store-auth-links"><Link href="/login">Đăng nhập</Link><Link href="/register">Đăng ký</Link></div>}
          {staff ? <Link href={staffHome(roles)} className="store-admin-link">Vào quản trị<ChevronRight size={16} /></Link> : <Link href="/cart" aria-label={`Giỏ hàng, ${cartCount ?? "chưa tải"} sản phẩm`} className="store-cart"><ShoppingCart size={23} /><span className="store-cart-label">Giỏ hàng</span><span className="store-cart-count">{cartCount ?? "–"}</span></Link>}
        </div>
      </div>

    </header>
    {staff && <div className="store-staff-preview">Bạn đang xem giao diện cửa hàng bằng tài khoản nhân viên.<Link href={staffHome(roles)}>Quay lại khu quản trị<ChevronRight size={14} /></Link></div>}
    <div className="site-container"><ShopNotice error={error} returnTo={pathname} /></div>
    <div id="main-content" tabIndex={-1} className="flex-1">{children}</div>
    <AssistantWidget/>
    <footer className="store-footer"><div className="site-container store-footer-main">
      <div className="store-footer-brand"><Brand /><p>Mua bán thiết bị đã qua sử dụng.<br />Xem hồ sơ, tình trạng và giá trước khi quyết định.</p></div>
      <div><h2>Mua thiết bị</h2><Link href="/shop">Sản phẩm đang niêm yết</Link><Link href="/shop?category=phone">Điện thoại</Link><Link href="/shop?category=laptop">Laptop</Link><Link href="/buying-guide">Tư vấn chọn máy</Link><Link href="/advice">Lời khuyên chuyên gia</Link><Link href="/compare">So sánh thiết bị</Link></div>
      <div><h2>Bán & thu đổi</h2><Link href="/trade-in">Định giá thiết bị</Link><Link href="/trade-in/requests">Theo dõi yêu cầu thu mua</Link><Link href="/support">Hướng dẫn đóng gói</Link><Link href="/support">Nhận lại máy sau kiểm định</Link></div>
      <div><h2>Tài khoản & hỗ trợ</h2><Link href="/register">Đăng ký tài khoản</Link><Link href="/orders">Đơn hàng của tôi</Link><Link href="/returns">Trả hàng / Hoàn tiền</Link><Link href="/support">Trung tâm trợ giúp</Link></div>
    </div><div className="site-container store-footer-bottom"><span>© {new Date().getFullYear()} ReLoop Tech</span><div className="policy-nav"><Link href="/about">Về ReLoop</Link><Link href="/policies">Giao nhận & hỗ trợ</Link><Link href="/privacy">Quyền riêng tư</Link><Link href="/terms">Điều kiện trải nghiệm</Link></div></div></footer>
  </div>;
}
