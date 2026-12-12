'use server';

import { z } from 'zod';
import type { AllyType } from '@/domain/ally/ally-type';
import type { BookingSelection } from '@/domain/booking/booking';
import {
  allergyDetailsValid,
  isAllergySeverity,
  normalizeAllergens,
} from '@/domain/booking/operations';
import type { ErrorCode } from '@/domain/shared/errors';
import { fromLocalDateTime } from '@/domain/shared/time';
import type {
  AllyId,
  BookingId,
  CourseId,
  DishId,
  Locale,
  PackageId,
  ZoneId,
} from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { getSessionUser, toActor } from '../session';

export type BookingFormState = { readonly errorCode?: ErrorCode } | undefined;

export interface BookingFormContext {
  readonly locale: Locale;
  readonly type: AllyType;
  readonly slug: string;
  readonly allyId: string;
}

const uuid = z.uuid();
const optionalText = z
  .string()
  .trim()
  .max(1000)
  .transform((v) => (v === '' ? null : v))
  .nullish()
  .transform((v) => v ?? null);

const bookingSchema = z.object({
  packageId: uuid,
  zoneId: uuid,
  date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
  time: z.string().regex(/^\d{2}:\d{2}$/),
  address: z.string().trim().min(5).max(300),
  guests: z.coerce.number().int().min(1).max(200),
  restrictions: optionalText,
  notes: optionalText,
  invoiceRfc: optionalText,
  invoiceName: optionalText,
  invoicePostalCode: optionalText,
  invoiceRegime: optionalText,
  invoiceCfdiUse: optionalText,
});

/** Recoge los platillos elegidos: campos `course:<id>` con uno o varios `dishId`. */
function readSelections(formData: FormData): BookingSelection[] {
  const selections: BookingSelection[] = [];
  for (const key of new Set(formData.keys())) {
    if (!key.startsWith('course:')) continue;
    const courseId = key.slice('course:'.length);
    for (const dishId of formData.getAll(key)) {
      if (
        typeof dishId === 'string' &&
        uuid.safeParse(courseId).success &&
        uuid.safeParse(dishId).success
      ) {
        selections.push({ courseId: courseId as CourseId, dishId: dishId as DishId });
      }
    }
  }
  return selections;
}

/**
 * Envía la solicitud de reserva (sin pago). Toda la validación y los montos los decide el servidor
 * en el caso de uso; aquí solo se traduce el formulario y se exige la sesión.
 */
export async function submitBookingAction(
  context: BookingFormContext,
  _previous: BookingFormState,
  formData: FormData,
): Promise<BookingFormState> {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale: context.locale });

  const parsed = bookingSchema.safeParse(Object.fromEntries(formData));
  if (!parsed.success) return { errorCode: 'validation_failed' };
  const input = parsed.data;

  const startsAt = fromLocalDateTime(input.date, input.time);
  if (!startsAt) return { errorCode: 'validation_failed' };

  // Alergias estructuradas (P-05): códigos de la lista cerrada y gravedad. La API valida la consistencia.
  const allergens = normalizeAllergens(formData.getAll('allergens'));
  const rawSeverity = formData.get('allergySeverity');
  const allergySeverity =
    allergens.length === 0 ? 'none' : isAllergySeverity(rawSeverity) ? rawSeverity : 'none';
  if (!allergyDetailsValid(allergens, allergySeverity, input.restrictions)) {
    return { errorCode: 'allergy_details_invalid' };
  }

  const wantsInvoice = formData.get('invoice') === 'on';
  if (
    wantsInvoice &&
    !(
      input.invoiceRfc &&
      input.invoiceName &&
      input.invoicePostalCode &&
      input.invoiceRegime &&
      input.invoiceCfdiUse
    )
  ) {
    return { errorCode: 'validation_failed' };
  }

  const { useCases } = await getContainer();
  const result = await useCases.submitBookingRequest.execute({
    dinerId: user.id,
    allyId: context.allyId as AllyId,
    packageId: input.packageId as PackageId,
    zoneId: input.zoneId as ZoneId,
    startsAt,
    address: input.address,
    guests: input.guests,
    selections: readSelections(formData),
    dietaryRestrictions: input.restrictions,
    // Con alérgenos la restricción es de salud: la API exige el consentimiento expreso.
    hasHealthRestrictions: formData.get('health') === 'on' || allergens.length > 0,
    healthConsent: formData.get('healthConsent') === 'on',
    allergens,
    allergySeverity,
    notes: input.notes,
    invoice: wantsInvoice
      ? {
          rfc: input.invoiceRfc!.toUpperCase(),
          legalName: input.invoiceName!,
          postalCode: input.invoicePostalCode!,
          taxRegime: input.invoiceRegime!,
          cfdiUse: input.invoiceCfdiUse!,
        }
      : null,
    acceptedTerms: formData.get('terms') === 'on',
  });
  if (!result.ok) return { errorCode: result.error.code };

  redirect({
    href: { pathname: `/bookings/${result.value.folio}`, query: { created: '1' } },
    locale: context.locale,
  });
}

/** Cancela una reserva. Quién cancela (comensal o aliado) se deduce de la sesión, nunca del formulario. */
export async function cancelBookingAction(locale: Locale, folio: string): Promise<void> {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });

  const { queries, useCases } = await getContainer();
  const view = await queries.getViewByFolio(folio);
  if (
    !view ||
    (view.diner.id !== user.id && view.ally.userId !== user.id && user.role !== 'admin')
  ) {
    redirect({ href: '/bookings', locale });
  }

  const result = await useCases.cancelBooking.execute({
    bookingId: view.booking.id as BookingId,
    actor: toActor(user),
    reason: 'standard',
    ...(user.role === 'admin' ? { onBehalfOf: 'diner' as const } : {}),
  });
  redirect({
    href: {
      pathname: `/bookings/${folio}`,
      ...(result.ok ? {} : { query: { error: result.error.code } }),
    },
    locale,
  });
}
