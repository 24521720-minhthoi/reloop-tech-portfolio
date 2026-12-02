import { Suspense } from "react";
import { NewDispute } from "@/components/community/disputes";
import { CustomerGate } from "@/components/community/customer-nav";
export default function NewCasePage() { return <CustomerGate><Suspense><NewDispute /></Suspense></CustomerGate>; }
