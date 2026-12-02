import { DisputeView } from "@/components/community/disputes";
export default function CasePage({ params }: { params: { id: string } }) { return <DisputeView id={params.id} mode="inspector" />; }
