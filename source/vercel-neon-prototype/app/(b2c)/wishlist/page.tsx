"use client";
import Link from "next/link";
import { Heart, ShoppingBag } from "lucide-react";
import { CustomerGate, CustomerNav } from "@/components/community/customer-nav";
import { FavoriteButton, useWishlist } from "@/components/wishlist";
import { ProductGrid } from "@/components/product-grid";
export default function WishlistPage() {
  const { data, ready } = useWishlist(); const available = data.items.flatMap(item => item.listing ? [item.listing] : []), unavailable = data.items.filter(item => !item.listing);
  return <CustomerGate><main className="site-container account-page"><CustomerNav /><div className="account-heading"><p className="store-kicker">BỘ SƯU TẬP CỦA BẠN</p><h1>Thiết bị yêu thích<span className="account-count">{data.listing_ids.length}</span></h1><p>Lưu những lựa chọn bạn quan tâm, quay lại so sánh khi đã sẵn sàng.</p></div>{!ready ? <p role="status">Đang tải danh sách yêu thích…</p> : !data.items.length ? <section className="account-empty"><Heart size={40} aria-hidden="true" /><h2>Một lựa chọn tốt luôn đáng để lưu lại.</h2><p>Chạm vào trái tim trên sản phẩm để bắt đầu bộ sưu tập của bạn.</p><Link href="/shop" className="btn-primary"><ShoppingBag size={18} />Khám phá cửa hàng</Link></section> : <><ProductGrid products={available} />{unavailable.length > 0 && <section className="account-panel"><h2>Thiết bị không còn niêm yết</h2><p>Mỗi chiếc máy chỉ có một. Bạn có thể bỏ lưu và tìm lựa chọn mới.</p>{unavailable.map(item => <div className="address-actions" key={item.listing_id}><span>Mã máy {item.listing_id.slice(0, 8).toUpperCase()}</span><FavoriteButton id={item.listing_id} /></div>)}</section>}</>}</main></CustomerGate>;
}
