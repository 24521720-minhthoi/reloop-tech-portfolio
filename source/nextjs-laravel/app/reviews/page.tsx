import { Suspense } from "react";
import { MyReviews } from "@/components/community/reviews";
import { CustomerGate } from "@/components/community/customer-nav";
export default function ReviewsPage() { return <CustomerGate><Suspense fallback={<p>Đang tải đánh giá…</p>}><MyReviews /></Suspense></CustomerGate>; }
