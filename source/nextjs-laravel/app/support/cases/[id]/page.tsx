import { DisputeView } from "@/components/community/disputes";
import { CustomerGate } from "@/components/community/customer-nav";
export default function CasePage({ params }: { params: { id: string } }) { return <CustomerGate><DisputeView id={params.id} mode="buyer" /></CustomerGate>; }
