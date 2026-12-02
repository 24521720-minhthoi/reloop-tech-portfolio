import { Suspense } from "react";
import { AdminInventory } from "@/components/admin/products";
import { AdminLoading } from "@/components/admin/ui";
export default function InventoryPage() { return <Suspense fallback={<AdminLoading />}><AdminInventory /></Suspense>; }
