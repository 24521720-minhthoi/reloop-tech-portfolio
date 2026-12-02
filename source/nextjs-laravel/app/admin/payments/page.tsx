import { Suspense } from 'react';
import { AdminPayments } from '@/components/admin/payments';
import { AdminLoading } from '@/components/admin/ui';

export default function PaymentsPage() {
  return <Suspense fallback={<AdminLoading />}><AdminPayments /></Suspense>;
}
