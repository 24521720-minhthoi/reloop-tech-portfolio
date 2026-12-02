import Link from "next/link";
import { Search } from "lucide-react";
export default function NotFound(){return <main className="site-container state-page"><Search size={40}/><p className="store-kicker">404 · CHƯA TÌM THẤY TRANG</p><h1>Một lối khác đang chờ bạn.</h1><p>Trang có thể đã thay đổi hoặc đường dẫn chưa đúng. Quay về cửa hàng để khám phá thiết bị.</p><Link href="/shop" className="btn-primary">Khám phá cửa hàng →</Link></main>;}
