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
import { WishlistProvider } from "@/components/wishlist";
import { SiteFrame } from "@/components/site-frame";

export const metadata: Metadata = {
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
        <WishlistProvider><SiteFrame>{children}</SiteFrame></WishlistProvider>
      </body>
    </html>
  );
}
