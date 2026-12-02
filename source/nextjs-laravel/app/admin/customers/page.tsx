import { Suspense } from "react";
import { AdminCustomers } from "@/components/admin/customers";
import { AdminLoading } from "@/components/admin/ui";
export default function CustomersPage() { return <Suspense fallback={<AdminLoading />}><AdminCustomers /></Suspense>; }
