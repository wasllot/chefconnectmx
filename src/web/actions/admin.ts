'use server';

import { z } from 'zod';
import type { Actor } from '@/application/actor';
import { Money } from '@/domain/shared/money';
import type { AllyId, BookingId, Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { backWith, failWith, field, fields } from '../flash';
import { getSessionUser, toActor } from '../session';

/** Solo un administrador con sesión; los casos de uso lo vuelven a verificar. */
async function adminFor(locale: Locale): Promise<Actor> {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });
  if (user.role !== 'admin') redirect({ href: '/', locale });
  return toActor(user);
}

const uuid = z.uuid();
const checked = <T extends string>(value: string, schema: z.ZodType<T>): T | null => {
  const parsed = schema.safeParse(value);
  return parsed.success ? parsed.data : null;
};
const invalid = (locale: Locale, path: string): never =>
  failWith(locale, path, 'validation_failed');

// ---- Aliados ---------------------------------------------------------------------------------

export async function reviewApplicationAction(
  locale: Locale,
  allyId: string,
  decision: 'approve' | 'reject',
  formData: FormData,
): Promise<void> {
  const actor = await adminFor(locale);
  // Las solicitudes de alta viven en su propia pestaña del panel de aliados.
  if (!uuid.safeParse(allyId).success) invalid(locale, '/admin/allies/applications');
  const { useCases } = await getContainer();
  const result = await useCases.reviewAllyApplication.execute({
    allyId: allyId as AllyId,
    actor,
    decision,
    note: field(formData, 'note'),
  });
  backWith(locale, '/admin/allies/applications', result, 'done');
}

export async function setAllyVisibilityAction(
  locale: Locale,
  allyId: string,
  visible: boolean,
): Promise<void> {
  const actor = await adminFor(locale);
  if (!uuid.safeParse(allyId).success) invalid(locale, '/admin/allies');
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/admin/allies',
    await useCases.setAllyVisibility.execute({ allyId: allyId as AllyId, visible, actor }),
    'done',
  );
}

export async function warnAllyAction(
  locale: Locale,
  allyId: string,
  formData: FormData,
): Promise<void> {
  const actor = await adminFor(locale);
  if (!uuid.safeParse(allyId).success) invalid(locale, '/admin/allies');
  const { useCases } = await getContainer();
  const result = await useCases.recordExternalContractingWarning.execute({
    allyId: allyId as AllyId,
    actor,
    reason: field(formData, 'reason'),
  });
  backWith(locale, '/admin/allies', result, 'done');
}

// ---- Reservas, reembolsos y pagos ------------------------------------------------------------

export async function cancelBookingAsAdminAction(
  locale: Locale,
  bookingId: string,
  reason: 'standard' | 'force_majeure',
  formData: FormData,
): Promise<void> {
  const actor = await adminFor(locale);
  const party = checked(field(formData, 'party') || 'diner', z.enum(['diner', 'ally']));
  if (!uuid.safeParse(bookingId).success || !party) invalid(locale, '/admin/bookings');
  const { useCases } = await getContainer();
  const result = await useCases.cancelBooking.execute({
    bookingId: bookingId as BookingId,
    actor,
    reason,
    onBehalfOf: party!,
  });
  backWith(locale, '/admin/bookings', result, 'done');
}

export async function executeRefundAction(locale: Locale, refundId: string): Promise<void> {
  const actor = await adminFor(locale);
  if (!uuid.safeParse(refundId).success) invalid(locale, '/admin/money');
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/admin/money',
    await useCases.executeRefund.execute({ refundId, actor }),
    'done',
  );
}

/** Crea un reembolso por el total de un pago con anomalía (el administrador lo ejecuta después). */
export async function refundAnomalyAction(
  locale: Locale,
  bookingId: string,
  paymentId: string,
  amountCents: number,
  formData: FormData,
): Promise<void> {
  const actor = await adminFor(locale);
  if (
    !uuid.safeParse(bookingId).success ||
    !uuid.safeParse(paymentId).success ||
    !Number.isSafeInteger(amountCents)
  )
    invalid(locale, '/admin/money');
  const { useCases } = await getContainer();
  const result = await useCases.createManualRefund.execute({
    bookingId: bookingId as BookingId,
    paymentId,
    amount: Money.fromCents(amountCents),
    reason: field(formData, 'reason') || 'Pago con anomalía',
    actor,
  });
  backWith(locale, '/admin/money', result, 'done');
}

// ---- Reclamaciones ---------------------------------------------------------------------------

export async function resolveClaimAction(
  locale: Locale,
  claimId: string,
  formData: FormData,
): Promise<void> {
  const actor = await adminFor(locale);
  if (!uuid.safeParse(claimId).success) invalid(locale, '/admin/claims');
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/admin/claims',
    await useCases.resolveClaim.execute({
      claimId,
      actor,
      resolution: field(formData, 'resolution'),
    }),
    'done',
  );
}

// ---- Liquidaciones ---------------------------------------------------------------------------

export async function registerPayoutAction(
  locale: Locale,
  allyId: string,
  formData: FormData,
): Promise<void> {
  const actor = await adminFor(locale);
  const bookingIds = fields(formData, 'booking').filter((id) => uuid.safeParse(id).success);
  if (!uuid.safeParse(allyId).success) invalid(locale, '/admin/payouts');
  const { useCases } = await getContainer();
  const result = await useCases.registerPayout.execute({
    allyId: allyId as AllyId,
    bookingIds: bookingIds as BookingId[],
    transferReference: field(formData, 'reference'),
    actor,
  });
  backWith(
    locale,
    '/admin/payouts',
    result,
    'done',
    result.ok ? { net: String(result.value.net.cents) } : {},
  );
}

// ---- Reseñas ---------------------------------------------------------------------------------

export async function moderateReviewAction(
  locale: Locale,
  reviewId: string,
  visible: boolean,
): Promise<void> {
  const actor = await adminFor(locale);
  if (!uuid.safeParse(reviewId).success) invalid(locale, '/admin/reviews');
  const { useCases } = await getContainer();
  backWith(
    locale,
    '/admin/reviews',
    await useCases.moderateReview.execute({ reviewId, visible, actor }),
    'done',
  );
}
