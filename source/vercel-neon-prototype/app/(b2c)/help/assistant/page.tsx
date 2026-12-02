import Link from "next/link";
import {AssistantChat} from "@/components/assistant-chat";
export const metadata={title:"Trợ lý tư vấn & hỗ trợ | ReLoop Tech"};
export default function Page(){return <main className="site-container assistant-page"><div className="assistant-page-heading"><p className="store-kicker">RELOOP CARE</p><h1>Có câu hỏi? Cùng tìm câu trả lời.</h1><p>Tư vấn chọn máy, đọc hồ sơ và hướng dẫn mua bán. Bạn luôn có thể chuyển sang nhân viên.</p><Link href="/support">Trung tâm trợ giúp →</Link></div><AssistantChat fullPage/></main>;}
