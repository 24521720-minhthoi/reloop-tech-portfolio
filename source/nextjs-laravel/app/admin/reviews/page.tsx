import { Suspense } from "react";
import { AdminReviews } from "@/components/community/reviews";
import { AdminLoading } from "@/components/admin/ui";
export default function ReviewsPage() { return <Suspense fallback={<AdminLoading />}><AdminReviews /></Suspense>; }
