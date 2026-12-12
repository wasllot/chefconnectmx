'use server';

import { z } from 'zod';
import type { UserRole } from '@/application/actor';
import { TEMPLATE_LIMITS } from '@/application/ports/booking-operations';
import { formatRejectionReason, REJECTION_REASONS } from '@/application/read-models/panels';
import { isCheckInStep, type CheckInStep } from '@/domain/booking/operations';
import type { BookingId, Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { backWith, failWith, field } from '../flash';
import { getSessionUser, toActor } from '../session';

/**
 * Acciones nuevas de los paneles. Como toda Server Action del proyecto, cada una verifica la sesión y el rol por su
 * cuenta (los casos de uso y la API lo vuelven a verificar) y termina redirigiendo con `?ok=` o `?error=`.
 */

const uuid = z.uuid();
const FOLIO = /^[A-Z0-9-]{4,32}$/;

/** Pantallas del aliado a las que se puede volver tras responder una solicitud. */
const ALLY_RETURN = ['/ally/requests', '/ally/today'] as const;
type AllyReturn = (typeof ALLY_RETURN)[number];
const allyReturn = (value: string): AllyReturn =>
  ALLY_RETURN.find((path) => path === value) ?? '/ally/requests';

async function allyUser(locale: Locale) {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });
  if (user.role !== 'ally') redirect({ href: '/', locale });
  return user;
}

async function adminUser(locale: Locale) {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });
  if (user.role !== 'admin') redirect({ href: '/', locale });
  return user;
}

// ---- Aliado: responder solicitudes ------------------------------------------------------------------

/**
 * Acepta una solicitud: se aparta la fecha y el comensal recibe el enlace de pago. Si la solicitud tiene alergias, el
 * formulario manda la confirmación expresa del aliado (`allergiesConfirmed`); sin ella la API responde
 * `allergies_not_confirmed` (P-05).
 */
export async function acceptRequestFromPanelAction(
  locale: Locale,
  bookingId: string,
  returnTo: string,
  formData?: FormData,
): Promise<void> {
  const user = await allyUser(locale);
  const back = allyReturn(returnTo);
  if (!uuid.safeParse(bookingId).success) failWith(locale, back, 'validation_failed');
  const { useCases } = await getContainer();
  const result = await useCases.acceptBookingRequest.execute({
    bookingId: bookingId as BookingId,
    actor: toActor(user),
    allergiesConfirmed: formData ? field(formData, 'allergiesConfirmed') === 'on' : false,
  });
  backWith(locale, back, result, 'accepted');
}

const rejectSchema = z
  .object({
    code: z.enum(REJECTION_REASONS),
    note: z.string().trim().max(500),
  })
  .refine((value) => value.code !== 'other' || value.note.length >= 3);

/**
 * Rechaza una solicitud con motivo obligatorio (lista + texto; el texto es obligatorio en «otro»). Se guarda como
 * `"<código>: <texto>"` para que las estadísticas agrupen por motivo (docs/API-PANELS.md, acuerdo 1).
 */
export async function rejectRequestWithReasonAction(
  locale: Locale,
  bookingId: string,
  returnTo: string,
  formData: FormData,
): Promise<void> {
  const user = await allyUser(locale);
  const back = allyReturn(returnTo);
  const parsed = rejectSchema.safeParse({
    code: field(formData, 'code'),
    note: field(formData, 'note'),
  });
  if (!uuid.safeParse(bookingId).success || !parsed.success)
    failWith(locale, back, 'validation_failed');
  const { useCases, operations, logger } = await getContainer();
  const result = await useCases.rejectBookingRequest.execute({
    bookingId: bookingId as BookingId,
    actor: toActor(user),
    reason: formatRejectionReason(parsed.data!.code, parsed.data!.note),
  });

  // «Guardar como plantilla» (A-02): de mejor esfuerzo, nunca bloquea ni deshace el rechazo.
  const templateName = field(formData, 'templateName').trim();
  if (result.ok && field(formData, 'saveTemplate') === 'on' && parsed.data!.note && templateName) {
    const language = field(formData, 'dinerLocale') === 'en' ? 'en' : 'es';
    const saved = await operations
      .saveTemplate({
        id: null,
        name: templateName.slice(0, TEMPLATE_LIMITS.name),
        reasonCode: parsed.data!.code,
        body: { es: '', en: '', [language]: parsed.data!.note },
      })
      .catch((error: unknown) => ({ ok: false as const, error }));
    if (!saved.ok) logger.warn('No se pudo guardar la plantilla de rechazo', { bookingId });
  }
  backWith(locale, back, result, 'rejected');
}

// ---- Aliado: check-in del día del evento (A-04) -----------------------------------------------------

/**
 * Marca un paso del check-in («Confirmar asistencia», «Voy en camino», «Inicié», «Terminé»). La API decide el orden, la
 * ventana y que sea el aliado de la reserva; aquí solo se valida la forma y se vuelve a la pantalla con el resultado.
 */
export async function checkInAction(
  locale: Locale,
  bookingId: string,
  step: string,
  returnTo: string,
): Promise<void> {
  const user = await allyUser(locale);
  const back = allyReturn(returnTo);
  const extra: Record<string, string> = back === '/ally/requests' ? { view: 'upcoming' } : {};
  if (!uuid.safeParse(bookingId).success || !isCheckInStep(step))
    failWith(locale, back, 'validation_failed', extra);
  const { operations } = await getContainer();
  const result = await operations.checkIn({
    bookingId: bookingId as BookingId,
    actor: toActor(user),
    step: step as CheckInStep,
  });
  backWith(locale, back, result, 'done', extra);
}

// ---- Aliado: plantillas de mensaje (A-02) ------------------------------------------------------------

const TEMPLATES_PATH = '/ally/requests/templates';

const templateSchema = z
  .object({
    name: z.string().trim().min(1).max(TEMPLATE_LIMITS.name),
    reasonCode: z.enum(REJECTION_REASONS).nullable(),
    bodyEs: z.string().trim().max(TEMPLATE_LIMITS.body),
    bodyEn: z.string().trim().max(TEMPLATE_LIMITS.body),
  })
  .refine((value) => value.bodyEs !== '' || value.bodyEn !== '');

/** Crea (`templateId` = null) o edita una plantilla de mensaje para rechazar. */
export async function saveTemplateAction(
  locale: Locale,
  templateId: string | null,
  formData: FormData,
): Promise<void> {
  await allyUser(locale);
  const reason = field(formData, 'reasonCode');
  const parsed = templateSchema.safeParse({
    name: field(formData, 'name'),
    reasonCode: reason === '' ? null : reason,
    bodyEs: field(formData, 'bodyEs'),
    bodyEn: field(formData, 'bodyEn'),
  });
  if ((templateId !== null && !uuid.safeParse(templateId).success) || !parsed.success)
    failWith(locale, TEMPLATES_PATH, 'validation_failed');
  const { operations } = await getContainer();
  const result = await operations.saveTemplate({
    id: templateId,
    name: parsed.data!.name,
    reasonCode: parsed.data!.reasonCode,
    body: { es: parsed.data!.bodyEs, en: parsed.data!.bodyEn },
  });
  backWith(locale, TEMPLATES_PATH, result, 'saved');
}

export async function deleteTemplateAction(locale: Locale, templateId: string): Promise<void> {
  await allyUser(locale);
  if (!uuid.safeParse(templateId).success) failWith(locale, TEMPLATES_PATH, 'validation_failed');
  const { operations } = await getContainer();
  const result = await operations.deleteTemplate(templateId);
  backWith(locale, TEMPLATES_PATH, result, 'done');
}

// ---- Administración: usuarios y roles --------------------------------------------------------------

const ROLES = ['diner', 'ally', 'admin', 'editor'] as const satisfies readonly UserRole[];

/** Cambia el rol de una cuenta (con bitácora en la API). Nadie puede cambiar su propio rol. */
export async function changeUserRoleAction(
  locale: Locale,
  userId: string,
  formData: FormData,
): Promise<void> {
  const user = await adminUser(locale);
  const role = z.enum(ROLES).safeParse(field(formData, 'role'));
  if (!uuid.safeParse(userId).success || !role.success)
    failWith(locale, '/admin/users', 'validation_failed');
  if (userId === user.id) failWith(locale, '/admin/users', 'forbidden');
  const { panels } = await getContainer();
  const result = await panels.changeUserRole(userId, role.data!);
  backWith(locale, '/admin/users', result, 'role');
}

// ---- Administración: cancelar desde el detalle de una reserva -------------------------------------

export async function cancelBookingFromDetailAction(
  locale: Locale,
  bookingId: string,
  folio: string,
  reason: 'standard' | 'force_majeure',
  formData: FormData,
): Promise<void> {
  const user = await adminUser(locale);
  const back = FOLIO.test(folio) ? `/admin/bookings/${folio}` : '/admin/bookings';
  const party = z.enum(['diner', 'ally']).safeParse(field(formData, 'party') || 'diner');
  if (!uuid.safeParse(bookingId).success || !party.success)
    failWith(locale, back, 'validation_failed');
  const { useCases } = await getContainer();
  const result = await useCases.cancelBooking.execute({
    bookingId: bookingId as BookingId,
    actor: toActor(user),
    reason,
    onBehalfOf: party.data!,
  });
  backWith(locale, back, result, 'done');
}
