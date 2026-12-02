import { Suspense } from "react";
import { AdminReturns } from "@/components/admin/returns";
import { AdminLoading } from "@/components/admin/ui";
export default function AdminReturnsPage(){return <Suspense fallback={<AdminLoading />}><AdminReturns /></Suspense>;}
