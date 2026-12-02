"use client";
import {CompareButton,HelpCard,PassportLookup,ProductOptions,Recommendations} from "@/components/discovery/product-advice";
import { ListingReviews } from "@/components/community/reviews";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { ChevronRight } from "lucide-react";
import { ApiError, getAccessToken, loginUrl } from "@/lib/api-client";
import { addToCart, getListing, Listing, money } from "@/lib/shop-api";
import { ShopNotice } from "@/components/shop-notice";
import { ProductGallery } from "@/components/product-gallery";
import "@/app/product-gallery.css";
import { useStaffSession } from "@/lib/access";
import { FavoriteButton } from "@/components/wishlist";

export default function ProductDetailPage() {
  const { id } = useParams<{ id: string }>();
  const router = useRouter();
  const staff = useStaffSession();
  const [listing, setListing] = useState<Listing | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(true);
  const [pending, setPending] = useState(false);
  const [added, setAdded] = useState(false);
  const returnTo = `/products/${id}`;

  useEffect(() => {
    let active = true;
    setLoading(true); setError(null); setListing(null); setAdded(false);
    getListing(id).then(data => { if (active) setListing(data); })
      .catch(error => { if (active) setError(error); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [id]);

  async function buy(checkout: boolean) {
    if (!getAccessToken()) { router.push(loginUrl(returnTo)); return; }
    setPending(true); setError(null);
    try {
      await addToCart(id);
      setAdded(true);
      if (checkout) router.push(`/checkout?items=${encodeURIComponent(id)}`);
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) router.push(loginUrl(returnTo));
      else setError(error);
    } finally { setPending(false); }
  }

  return <main className="site-container product-detail-page">
    <nav className="product-breadcrumb" aria-label="Đường dẫn"><Link href="/">Trang chủ</Link><ChevronRight size={11} /><Link href="/shop">Thiết bị đã qua sử dụng</Link>{listing && <><ChevronRight size={11} /><span>{listing.title}</span></>}</nav>
    <ShopNotice error={error} returnTo={returnTo} />
    {loading && <p role="status" className="py-12 text-sm text-stone-500">Đang tải sản phẩm…</p>}
    {!loading && !listing && <div className="store-catalog-empty"><h1>Sản phẩm không còn được niêm yết hoặc không tồn tại.</h1><Link href="/shop" className="store-text-link mt-4">Xem thiết bị đang bán</Link></div>}
    {listing && <>
      <div className="product-detail-layout">
        <ProductGallery key={listing.listing_id} name={listing.title} imageUrl={listing.image_url} galleryUrls={listing.gallery_urls} />
        <section id="purchase-information" className="product-detail-information">
          <p className="product-detail-brand">{listing.device_unit?.product_model?.brand?.name || "RELOOP"} · ĐÃ QUA SỬ DỤNG</p>
          <h1>{listing.title}</h1>
          <p className="product-detail-sku">Mã sản phẩm: {listing.listing_id.slice(0, 8).toUpperCase()}</p>
          <dl className="product-detail-facts"><div><dt>Phân hạng</dt><dd>{listing.grade_label_vn}</dd></div>{listing.source_condition&&<div><dt>Ngoại hình</dt><dd>{listing.source_condition}</dd></div>}<div><dt>Model</dt><dd>{listing.device_unit?.product_model?.model_name || listing.title}</dd></div></dl>
          <p className="product-detail-price">{money(listing.price)}</p>
          <p className="product-detail-stock">{listing.status === "ACTIVE" ? "Đang niêm yết · Sẵn sàng đặt hàng" : "Thiết bị đang được giữ chỗ"}</p>
          <ProductOptions listing={listing}/><div className="product-detail-buy">{staff ? <Link className="btn-primary" href="/admin/products">Quản lý sản phẩm</Link> : <><button disabled={pending || listing.status !== "ACTIVE"} onClick={() => buy(false)} className="btn-primary">{pending ? "Đang xử lý…" : added ? "Đã thêm vào giỏ" : "Thêm vào giỏ"}</button><button disabled={pending || listing.status !== "ACTIVE"} onClick={() => buy(true)} className="btn-secondary">Mua ngay</button></>}</div>
          <div className="product-save-actions"><CompareButton id={id}/><FavoriteButton id={id}/></div>{listing.description && <p className="product-description">{listing.description}</p>}
          {added && <Link href="/cart" className="store-text-link mt-4">Xem giỏ hàng →</Link>}
          <div className="product-detail-notes"><h2>Phân hạng & tình trạng</h2><p>{listing.device_passport_tab.grade_badge.criteria || "Xem thông tin từng hạng mục trong hồ sơ sản phẩm."}</p><a href="#device-passport" className="store-text-link">Xem hồ sơ thiết bị<ChevronRight size={13} /></a></div>
          <Link href="/support" className="product-detail-support">Giao nhận, phân hạng & hỗ trợ sau mua<ChevronRight size={13} /></Link>
        </section>
      </div>
      <nav className="product-detail-tabs" aria-label="Thông tin sản phẩm"><a href="#device-passport">Hồ sơ thiết bị</a><a href="#purchase-information">Giá & tình trạng</a><a href="#product-reviews">Đánh giá từ người mua</a><Link href="/support">Giao nhận & trả hàng</Link></nav>
      <section id="device-passport" className="product-passport">
        <div className="store-section-heading"><h2>Hồ sơ tình trạng thiết bị</h2><span className="text-xs text-stone-500">{listing.device_passport_tab.passport_code}</span></div>
        <div className="passport-table-wrap"><table className="passport-table"><thead><tr><th scope="col">Hạng mục</th><th scope="col">Kết quả</th><th scope="col">Ghi chú</th></tr></thead><tbody>{listing.device_passport_tab.checklist.map((item, index) => <tr key={index}><th scope="row">{item.component_name}</th><td className={item.status === "PASS" ? "text-emerald-800" : "text-amber-800"}>{item.status === "PASS" ? "Đạt" : item.status === "REPLACED" ? "Đã thay thế" : item.status === "OBSERVED" ? "Đã ghi nhận" : item.status === "UNKNOWN" ? "Chờ cập nhật" : "Cần lưu ý"}</td><td>{item.note}</td></tr>)}</tbody></table></div>
      </section>
      {listing.source_specs && Object.keys(listing.source_specs).length > 0 && <section className="product-passport"><h2>Thông số kỹ thuật</h2><p>Thông số theo model và cấu hình sản phẩm.</p><div className="passport-table-wrap"><table className="passport-table"><tbody>{Object.entries(listing.source_specs).map(([key,value]) => <tr key={key}><th scope="row">{key}</th><td>{String(value)}</td></tr>)}</tbody></table></div></section>}
      <PassportLookup id={id}/><ListingReviews listingId={id} /><HelpCard listingId={id}/><Recommendations listing={listing}/>
    </>}
  </main>;
}
