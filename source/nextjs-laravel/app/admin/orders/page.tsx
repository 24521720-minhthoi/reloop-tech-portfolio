import { Suspense } from "react";
import { AdminOrders } from "@/components/admin/orders";
import { AdminLoading } from "@/components/admin/ui";
export default function OrdersPage() { return <Suspense fallback={<AdminLoading />}><AdminOrders /></Suspense>; }
