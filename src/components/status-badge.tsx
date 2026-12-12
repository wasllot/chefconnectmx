import { getTranslations } from 'next-intl/server';
import type { BookingStatus } from '@/domain/booking/booking';

const STYLES: Record<BookingStatus, string> = {
  requested: 'bg-amber-100 text-amber-900',
  accepted: 'bg-sky-100 text-sky-900',
  confirmed: 'bg-emerald-100 text-emerald-900',
  completed: 'bg-emerald-50 text-emerald-800',
  settled: 'bg-emerald-50 text-emerald-800',
  rejected: 'bg-stone-200 text-stone-700',
  expired: 'bg-stone-200 text-stone-700',
  cancelled: 'bg-red-100 text-red-800',
  refunded: 'bg-violet-100 text-violet-800',
};

export async function StatusBadge({ status }: { status: BookingStatus }) {
  const t = await getTranslations('status');
  return (
    <span className={`inline-block rounded-full px-3 py-1 text-xs font-semibold ${STYLES[status]}`}>
      {t(status)}
    </span>
  );
}
