import { Suspense } from "react";
import { DisputeList } from "@/components/community/disputes";
import { AdminLoading } from "@/components/admin/ui";
export default function CasesPage() { return <Suspense fallback={<AdminLoading />}><DisputeList mode="inspector" /></Suspense>; }
