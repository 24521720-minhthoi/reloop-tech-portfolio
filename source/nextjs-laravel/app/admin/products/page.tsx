import { Suspense } from "react";
import { AdminProducts } from "@/components/admin/products";
import { AdminLoading } from "@/components/admin/ui";
export default function ProductsPage() { return <Suspense fallback={<AdminLoading />}><AdminProducts /></Suspense>; }
