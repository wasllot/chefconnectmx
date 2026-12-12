import { getTranslations } from 'next-intl/server';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import type { AllyStatus } from '@/domain/ally/ally-profile';
import type { BookingStatus } from '@/domain/booking/booking';

/** Tono de cada estado de reserva: espera (aviso), en curso (info), bien (éxito), cerrado (neutro), problema (error). */
export const BOOKING_TONES: Readonly<Record<BookingStatus, BadgeTone>> = {
  requested: 'warning',
  accepted: 'info',
  confirmed: 'success',
  completed: 'success',
  settled: 'gold',
  rejected: 'neutral',
  expired: 'neutral',
  cancelled: 'danger',
  refunded: 'neutral',
};

export const ALLY_TONES: Readonly<Record<AllyStatus, BadgeTone>> = {
  pending: 'warning',
  approved: 'success',
  rejected: 'neutral',
  hidden: 'danger',
  removed: 'neutral',
};

export async function BookingStatusPill({ status }: { status: BookingStatus }) {
  const t = await getTranslations('panel.bookingStatus');
  return (
    <Badge tone={BOOKING_TONES[status]} dot>
      {t(status)}
    </Badge>
  );
}

export async function AllyStatusPill({ status }: { status: AllyStatus }) {
  const t = await getTranslations('panel.allyStatus');
  return (
    <Badge tone={ALLY_TONES[status]} dot>
      {t(status)}
    </Badge>
  );
}
