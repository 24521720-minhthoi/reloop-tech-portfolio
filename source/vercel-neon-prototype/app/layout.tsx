import type { Metadata } from "next";
import "./typography.css";
import "./design-tokens.css";
import "./globals.css";
import "./checkout.css";
import "./retail-theme.css";
import "./admin.css";
import "./community.css";
import "./discovery.css";
import "./journal.css";
import "./storefront.css";
import "./home-feedback.css";
import "./assistant.css";
import "./vouchers.css";
import "./payouts.css";
import "./shipping.css";
import "./after-sales.css";
import "./account.css";
import "./demo.css";
import Link from "next/link";
import { WishlistProvider } from "@/components/wishlist";
import { SiteFrame } from "@/components/site-frame";

export const dynamic = "force-dynamic";

export const metadata: Metadata = {
  metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL || (process.env.VERCEL_PROJECT_PRODUCTION_URL ? `https://${process.env.VERCEL_PROJECT_PRODUCTION_URL}` : "http://localhost:3000")),
  icons: { icon: "/favicon.svg" },
  robots: { index: false, follow: false },
  openGraph: { title: "ReLoop Tech — Công nghệ thêm một vòng đời", description: "Trải nghiệm hệ thống mua bán, thu mua và kiểm định thiết bị công nghệ tuần hoàn.", locale: "vi_VN", type: "website", images: ["/images/editorial/phone.jpg"] },
  title: "ReLoop Tech - Mua Bán & Thu Cũ Đổi Mới Đồ Công Nghệ",
  description: "Mua thiết bị có hồ sơ kiểm định, nhận báo giá thu mua minh bạch và theo dõi giao nhận, trả hàng tại ReLoop Tech.",
};

export default function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <html lang="vi">
      <body>
        <div className="demo-notice">Bản trải nghiệm ReLoop · Dữ liệu minh họa · Không phát sinh giao dịch tiền thật<Link href="/login">Đổi vai trải nghiệm →</Link></div>
        <WishlistProvider><SiteFrame>{children}</SiteFrame></WishlistProvider>
      </body>
    </html>
  );
}
