"use client";

import { ReactNode, useEffect, useRef } from "react";
import { ChevronLeft, ChevronRight, PackageSearch, RefreshCw } from "lucide-react";
import { labels, Page } from "@/lib/admin-api";
import { ShopNotice } from "../shop-notice";

export function AdminHeading({ title, description, children }: { title: string; description: string; children?: ReactNode }) {
  return <div className="admin-heading"><div><h1>{title}</h1><p>{description}</p></div><div className="admin-heading-actions">{children}</div></div>;
}
export function StatusBadge({ status, label }: { status: string; label?: string }) {
  return <span className={`admin-badge ${["PENDING", "PENDING_PAYMENT", "RESERVED", "REFUND_PENDING", "UNFULFILLED", "IN_STOCK"].includes(status) ? "is-pending" : ["BLOCKED", "CANCELLED", "EXPIRED"].includes(status) ? "is-muted" : ""}`}>{label || labels[status] || status}</span>;
}
export function AdminLoading() { return <div className="admin-loading" role="status"><RefreshCw size={19} className="animate-spin" />Đang tải dữ liệu…</div>; }
export function AdminFeedback({ error, success }: { error?: unknown; success?: string }) { return <><ShopNotice error={error} returnTo="/admin" />{success && <p className="admin-success" role="status">{success}</p>}</>; }
export function EmptyState({ title = "Chưa có dữ liệu", children }: { title?: string; children?: ReactNode }) { return <div className="admin-empty"><PackageSearch size={30} strokeWidth={1.4} /><h3>{title}</h3><p>{children || "Dữ liệu sẽ xuất hiện khi có hoạt động thực tế."}</p></div>; }
export function Pagination({ page, onChange }: { page?: Pick<Page<unknown>, "current_page" | "last_page" | "total" | "from" | "to">; onChange: (value: number) => void }) {
  if (!page) return null;
  return <div className="admin-pagination"><span>{page.total ? `${page.from}–${page.to} trên ${page.total} kết quả` : "0 kết quả"}</span><div><button aria-label="Trang trước" disabled={page.current_page <= 1} onClick={() => onChange(page.current_page - 1)}><ChevronLeft size={17} /></button><span>Trang {page.current_page} / {page.last_page}</span><button aria-label="Trang sau" disabled={page.current_page >= page.last_page} onClick={() => onChange(page.current_page + 1)}><ChevronRight size={17} /></button></div></div>;
}
export function Drawer({ title, close, children }: { title: string; close: () => void; children: ReactNode }) {
  const panel = useRef<HTMLElement>(null); const onClose = useRef(close); onClose.current = close;
  useEffect(() => {
    const previous = document.activeElement as HTMLElement | null; const overflow = document.body.style.overflow;
    document.body.style.overflow = "hidden"; panel.current?.querySelector<HTMLButtonElement>("button")?.focus();
    const keyboard = (event: KeyboardEvent) => {
      if (event.key === "Escape") { event.preventDefault(); onClose.current(); }
      if (event.key === "Tab") {
        const elements = [...(panel.current?.querySelectorAll<HTMLElement>('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]') || [])].filter(element => element.offsetParent !== null);
        const first = elements[0]; const last = elements[elements.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
      }
    };
    window.addEventListener("keydown", keyboard);
    return () => { document.body.style.overflow = overflow; window.removeEventListener("keydown", keyboard); previous?.focus(); };
  }, []);
  return <div className="admin-dialog-backdrop" onClick={close}><section ref={panel} role="dialog" aria-modal="true" aria-label={title} className="admin-drawer" onClick={event => event.stopPropagation()}><div className="admin-drawer-title"><h2>{title}</h2><button aria-label="Đóng bảng chi tiết" onClick={close}>Đóng ×</button></div>{children}</section></div>;
}
