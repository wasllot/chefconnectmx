'use server';

import { z } from 'zod';
import { CLAIM_TYPES } from '@/domain/booking/claims';
import { fromLocalDateTime } from '@/domain/shared/time';
import type { BookingId, Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { backWith, failWith, field, intField } from '../flash';
import { getSessionUser, toActor } from '../session';

async function dinerFor(locale: Locale, folio: string) {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });
  const { queries } = await getContainer();
  const view = await queries.getViewByFolio(folio);
  // Quien no es parte de la reserva ni administrador la ve como inexistente.
  if (!view || (view.diner.id !== user.id && user.role !== 'admin'))
    redirect({ href: '/bookings', locale });
  return { actor: toActor(user), view };
}

const path = (folio: string) => `/bookings/${folio}`;
const invalid = (locale: Locale, folio: string): never =>
  failWith(locale, path(folio), 'validation_failed');

export async function submitReviewAction(
  locale: Locale,
  folio: string,
  formData: FormData,
): Promise<void> {
  const { actor, view } = await dinerFor(locale, folio);
  const { useCases } = await getContainer();
  const result = await useCases.submitReview.execute({
    bookingId: view.booking.id as BookingId,
    actor,
    rating: intField(formData, 'rating'),
    comment: field(formData, 'comment') || null,
  });
  backWith(locale, path(folio), result, 'reviewed');
}

export async function openClaimAction(
  locale: Locale,
  folio: string,
  formData: FormData,
): Promise<void> {
  const { actor, view } = await dinerFor(locale, folio);
  const type = z.enum(CLAIM_TYPES).safeParse(field(formData, 'type'));
  if (!type.success) invalid(locale, folio);
  const { useCases } = await getContainer();
  const result = await useCases.openClaim.execute({
    bookingId: view.booking.id as BookingId,
    actor,
    type: type.data!,
    description: field(formData, 'description'),
  });
  backWith(locale, path(folio), result, 'claimed');
}

export async function rescheduleAction(
  locale: Locale,
  folio: string,
  formData: FormData,
): Promise<void> {
  const { actor, view } = await dinerFor(locale, folio);
  const newStartsAt = fromLocalDateTime(field(formData, 'date'), field(formData, 'time'));
  if (!newStartsAt) invalid(locale, folio);
  const { useCases } = await getContainer();
  const result = await useCases.rescheduleBooking.execute({
    bookingId: view.booking.id as BookingId,
    actor,
    newStartsAt: newStartsAt!,
  });
  backWith(locale, path(folio), result, 'rescheduled');
}
