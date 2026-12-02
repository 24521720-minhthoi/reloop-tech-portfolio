"use client";
import { createContext, useCallback, useContext, useEffect, useRef, useState } from "react";
import { Heart } from "lucide-react";
import { usePathname, useRouter } from "next/navigation";
import { apiRequest, getAccessToken, loginUrl } from "@/lib/api-client";
import { getWishlist, Wishlist } from "@/lib/account-api";
import { useStaffSession } from "@/lib/access";
const empty: Wishlist = { listing_ids: [], items: [] };
const WishlistContext = createContext<{ data: Wishlist; ready: boolean; refresh: () => Promise<void>; toggle: (id: string) => Promise<void>; busy: Set<string> }>({ data: empty, ready: false, refresh: async () => {}, toggle: async () => {}, busy: new Set() });
export function WishlistProvider({ children }: { children: React.ReactNode }) {
  const [data, setData] = useState<Wishlist>(empty), [ready, setReady] = useState(false), [busy, setBusy] = useState(new Set<string>());
  const locks = useRef(new Set<string>()), dataRef = useRef(data); dataRef.current = data;
  const refresh = useCallback(async () => {
    const token = getAccessToken(); let roles: string[] = [];
    try { roles = JSON.parse(localStorage.getItem("reloop_user") || "{}").roles || []; } catch {}
    if (!token || !roles.includes("BUYER") || roles.some(role => ["ADMIN", "INSPECTOR"].includes(role))) { setData(empty); setReady(true); return; }
    try { const value = await getWishlist(); if (getAccessToken() === token) setData(value); }
    finally { if (getAccessToken() === token) setReady(true); }
  }, []);
  useEffect(() => { const reload = () => { setReady(false); void refresh().catch(() => {}); }; reload(); window.addEventListener("reloop:auth", reload); return () => window.removeEventListener("reloop:auth", reload); }, [refresh]);
  async function toggle(id: string) {
    if (locks.current.has(id)) return; locks.current.add(id); setBusy(new Set(locks.current));
    try { await apiRequest(`/buyer/wishlist/${encodeURIComponent(id)}`, { method: dataRef.current.listing_ids.includes(id) ? "DELETE" : "PUT" }); await refresh(); }
    finally { locks.current.delete(id); setBusy(new Set(locks.current)); }
  }
  return <WishlistContext.Provider value={{ data, ready, refresh, toggle, busy }}>{children}</WishlistContext.Provider>;
}
export const useWishlist = () => useContext(WishlistContext);
export function FavoriteButton({ id, compact = false }: { id: string; compact?: boolean }) {
  const { data, toggle, busy } = useWishlist(); const router = useRouter(), pathname = usePathname(), staff = useStaffSession(); const [error, setError] = useState(""); const saved = data.listing_ids.includes(id);
  if (staff) return null;
  return <span className={compact ? "favorite-control is-compact" : "favorite-control"}><button type="button" className="favorite-button" disabled={busy.has(id)} aria-pressed={saved} aria-label={saved ? "Bỏ lưu thiết bị yêu thích" : "Lưu thiết bị yêu thích"} title={saved ? "Bỏ yêu thích" : "Lưu để xem sau"} onClick={async () => { if (!getAccessToken()) { router.push(loginUrl(pathname)); return; } setError(""); try { await toggle(id); } catch (error) { setError(error instanceof Error ? error.message : "Không thể lưu thiết bị."); } }}><Heart size={19} fill={saved ? "currentColor" : "none"} aria-hidden="true" />{!compact && <span>{busy.has(id) ? "Đang lưu…" : saved ? "Đã lưu yêu thích" : "Lưu để xem sau"}</span>}</button>{error && <span className="favorite-error" role="alert">{error}</span>}</span>;
}
