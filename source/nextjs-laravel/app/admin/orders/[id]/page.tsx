import { AdminOrderDetail } from "@/components/admin/orders";
export default function OrderPage({ params }: { params: { id: string } }) { return <AdminOrderDetail id={params.id} />; }
