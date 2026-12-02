import { Suspense } from "react";
import { DisputeList } from "@/components/community/disputes";
import { CustomerGate } from "@/components/community/customer-nav";
export default function CasesPage() { return <CustomerGate><Suspense><DisputeList mode="buyer" /></Suspense></CustomerGate>; }
