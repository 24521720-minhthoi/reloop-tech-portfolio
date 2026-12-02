"use client";

import Link from "next/link";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { Check } from "lucide-react";
import { ApiError, getAccessToken, loginUrl } from "@/lib/api-client";
import { addToCart, Listing, money } from "@/lib/shop-api";
import { ShopNotice } from "./shop-notice";
import { DeviceArt } from "./device-art";
import { useStaffSession } from "@/lib/access";
import { FavoriteButton } from "./wishlist";

export function ProductGrid({ products }: { products: Listing[] }) {
  const router = useRouter();
  const staff = useStaffSession();
  const [pending, setPending] = useState<Record<string, boolean>>({});
  const [added, setAdded] = useState<Record<string, boolean>>({});
  const [error, setError] = useState<unknown>(null);

  async function add(id: string) {
    if (!getAccessToken()) { router.push(loginUrl("/shop")); return; }
    setPending(previous => ({ ...previous, [id]: true }));
    setError(null);
    try { await addToCart(id); setAdded(previous => ({ ...previous, [id]: true })); }
    catch (error) {
      if (error instanceof ApiError && error.status === 401) router.push(loginUrl("/shop"));
      else setError(error);
    } finally { setPending(previous => ({ ...previous, [id]: false })); }
  }

  return <>
    <ShopNotice error={error} returnTo="/" />
    <div className="retail-product-grid">
      {products.map(item => <article key={item.listing_id} className="retail-product">
        <FavoriteButton id={item.listing_id} compact />
        <Link href={`/products/${item.listing_id}`}>
          <div className="retail-product-image"><DeviceArt name={item.title} imageUrl={item.image_url} /></div>
          <p className="retail-product-condition">{item.grade_label_vn}</p>
          <h3>{item.title}</h3>
          <p className="retail-product-model">{item.device_unit?.product_model?.brand?.name || "ReLoop"} · {item.device_unit?.product_model?.model_name}</p>
          <p className="retail-product-price">{money(item.price)}</p>
          <p className="retail-product-reference">Mã máy: {item.listing_id.slice(0, 8).toUpperCase()}</p>
        </Link>
        {staff ? <Link href="/admin/products" className="store-text-link mt-4">Quản lý sản phẩm →</Link> : <button onClick={() => add(item.listing_id)} disabled={pending[item.listing_id] || item.status !== "ACTIVE"}>{added[item.listing_id] && <Check size={13} />}{item.status !== "ACTIVE" ? "Đang được giữ chỗ" : pending[item.listing_id] ? "Đang thêm…" : added[item.listing_id] ? "Đã thêm vào giỏ" : "Thêm vào giỏ"}</button>}
      <Link href={`/compare?add=${item.listing_id}`} className="product-compare-link">So sánh với máy khác →</Link></article>)}
    </div>
  </>;
}
