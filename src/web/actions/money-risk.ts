'use server';

import { z } from 'zod';
import { CLAIM_OUTCOMES } from '@/application/ports/money-risk';
import type { UploadedFile } from '@/application/uploads';
import { CLAIM_TYPES } from '@/domain/booking/claims';
import { Money } from '@/domain/shared/money';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { backWith, failWith, field } from '../flash';
import { getSessionUser } from '../session';

/**
 * Acciones de dinero y riesgo (F5): reclamaciones con evidencia, contracargos, antifraude de la CLABE y bandeja de correos. Cada
 * una verifica la sesión y el rol aquí, y la API lo vuelve a verificar (y decide las reglas: plazos, topes, retenciones).
 */

const uuid = z.uuid();
const invalid = (locale: Locale, path: string): never =>
  failWith(locale, path, 'validation_failed');

async function userWithRole(locale: Locale, roles: readonly string[]) {
  const user = await getSessionUser();
  if (!user) redirect({ href: '/login', locale });
  if (!roles.includes(user.role)) redirect({ href: '/', locale });
  return user;
}

/** Los archivos elegidos en un `<input type="file" multiple name="evidence">` (los vacíos se ignoran). */
async function evidenceFiles(formData: FormData): Promise<UploadedFile[]> {
  const files: UploadedFile[] = [];
  for (const value of formData.getAll('evidence')) {
    if (!(value instanceof File) || value.size === 0) continue;
    files.push({
      fileName: value.name,
      contentType: value.type,
      data: new Uint8Array(await value.arrayBuffer()),
    });
  }
  return files;
}

/** Pesos capturados («1500», «1,500.50») a `Money`; vacío = `null`; inválido = `undefined`. */
function pesosField(formData: FormData, name: string): Money | null | undefined {
  const raw = field(formData, name).replace(/[\s,$]/g, '');
  if (raw === '') return null;
  if (!/^\d+(\.\d{1,2})?$/.test(raw)) return undefined;
  return Money.fromCents(Math.round(Number(raw) * 100));
}

// ---- M-03 · Reclamaciones ---------------------------------------------------------------------

/** El comensal abre una reclamación con fotos o PDF (detalle de la reserva). */
export async function openClaimWithEvidenceAction(
  locale: Locale,
  folio: string,
  formData: FormData,
): Promise<void> {
  const path = `/bookings/${folio}`;
  const user = await userWithRole(locale, ['diner', 'admin']);
  const { queries, moneyRisk } = await getContainer();
  const view = await queries.getViewByFolio(folio);
  if (!view || (view.diner.id !== user.id && user.role !== 'admin'))
    redirect({ href: '/bookings', locale });
  const type = z.enum(CLAIM_TYPES).safeParse(field(formData, 'type'));
  if (!type.success) invalid(locale, path);

  const result = await moneyRisk.openClaim({
    bookingId: view!.booking.id,
    type: type.data!,
    description: field(formData, 'description'),
    files: await evidenceFiles(formData),
  });
  backWith(locale, path, result, 'claimed');
}

/** El aliado responde una reclamación con su versión y su evidencia. */
export async function respondToClaimAction(
  locale: Locale,
  claimId: string,
  formData: FormData,
): Promise<void> {
  await userWithRole(locale, ['ally']);
  if (!uuid.safeParse(claimId).success) invalid(locale, '/ally/claims');
  const { moneyRisk } = await getContainer();
  const result = await moneyRisk.respondToClaim({
    claimId,
    response: field(formData, 'response'),
    files: await evidenceFiles(formData),
  });
  backWith(locale, '/ally/claims', result, 'done');
}

/** El administrador resuelve con un resultado tipificado (reembolso parcial/total, crédito o sin cambio). */
export async function resolveClaimWithOutcomeAction(
  locale: Locale,
  claimId: string,
  formData: FormData,
): Promise<void> {
  await userWithRole(locale, ['admin']);
  const outcome = z.enum(CLAIM_OUTCOMES).safeParse(field(formData, 'outcome'));
  const amount = pesosField(formData, 'amount');
  const allyCharge = pesosField(formData, 'allyCharge');
  if (
    !uuid.safeParse(claimId).success ||
    !outcome.success ||
    amount === undefined ||
    allyCharge === undefined
  )
    invalid(locale, '/admin/claims');

  const { moneyRisk } = await getContainer();
  const result = await moneyRisk.resolveClaim({
    claimId,
    resolution: field(formData, 'resolution'),
    outcome: outcome.data!,
    amount: amount ?? null,
    allyCharge: allyCharge ?? null,
  });
  backWith(locale, '/admin/claims', result, 'done');
}

// ---- M-04 · Contracargos ----------------------------------------------------------------------

export async function changeDisputeStatusAction(
  locale: Locale,
  disputeId: string,
  status: 'submitted' | 'won' | 'lost',
  formData: FormData,
): Promise<void> {
  await userWithRole(locale, ['admin']);
  if (!uuid.safeParse(disputeId).success) invalid(locale, '/admin/disputes');
  const { moneyRisk } = await getContainer();
  const result = await moneyRisk.changeDisputeStatus({
    disputeId,
    status,
    note: field(formData, 'note'),
  });
  backWith(locale, '/admin/disputes', result, 'done');
}

/** Solo desarrollo: contracargo simulado sobre el pago aprobado de una reserva. */
export async function simulateChargebackAction(locale: Locale, formData: FormData): Promise<void> {
  await userWithRole(locale, ['admin']);
  const folio = field(formData, 'folio').trim().toUpperCase();
  const { moneyRisk, dev } = await getContainer();
  if (!dev || !/^[A-Z0-9-]{4,32}$/.test(folio)) invalid(locale, '/admin/disputes');
  backWith(locale, '/admin/disputes', await moneyRisk.simulateChargeback(folio), 'done');
}

// ---- M-06 · Antifraude de la CLABE ------------------------------------------------------------

export async function releaseHoldAction(
  locale: Locale,
  holdId: string,
  formData: FormData,
): Promise<void> {
  await userWithRole(locale, ['admin']);
  if (!uuid.safeParse(holdId).success) invalid(locale, '/admin/payouts');
  const { moneyRisk } = await getContainer();
  backWith(
    locale,
    '/admin/payouts',
    await moneyRisk.releaseHold(holdId, field(formData, 'note')),
    'done',
  );
}

export async function blockClabeAction(locale: Locale, formData: FormData): Promise<void> {
  await userWithRole(locale, ['admin']);
  const { moneyRisk } = await getContainer();
  const result = await moneyRisk.blockClabe(field(formData, 'clabe'), field(formData, 'reason'));
  backWith(locale, '/admin/payouts/blocklist', result, 'done');
}

export async function unblockClabeAction(locale: Locale, id: string): Promise<void> {
  await userWithRole(locale, ['admin']);
  if (!uuid.safeParse(id).success) invalid(locale, '/admin/payouts/blocklist');
  const { moneyRisk } = await getContainer();
  backWith(locale, '/admin/payouts/blocklist', await moneyRisk.unblockClabe(id), 'done');
}

// ---- M-07 · Bandeja de salida -----------------------------------------------------------------

export async function resendEmailAction(locale: Locale, id: number): Promise<void> {
  await userWithRole(locale, ['admin']);
  if (!Number.isSafeInteger(id) || id < 1) invalid(locale, '/admin/emails');
  const { moneyRisk } = await getContainer();
  backWith(locale, '/admin/emails', await moneyRisk.resendEmail(id), 'done', { id: String(id) });
}

/** Solo desarrollo: simula el servidor de correo caído (o lo restablece). */
export async function setMailOutageAction(locale: Locale, down: boolean): Promise<void> {
  await userWithRole(locale, ['admin']);
  const { moneyRisk, dev } = await getContainer();
  if (!dev) invalid(locale, '/admin/emails');
  backWith(locale, '/admin/emails', await moneyRisk.setMailOutage(down), 'done');
}
