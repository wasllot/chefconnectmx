import { fail, ok, type Result } from '../shared/result';
import { addHours } from '../shared/time';
import type { BusinessRules } from '../rules/business-rules';
import type { Booking } from './booking';

export const CLAIM_TYPES = ['noncompliance', 'health', 'damage'] as const;
export type ClaimType = (typeof CLAIM_TYPES)[number];

/** Fecha límite para reclamar: el incumplimiento, 1 h después del servicio; salud o daños, 24 h (RF-12). */
export function claimDeadline(type: ClaimType, serviceEndsAt: Date, rules: BusinessRules): Date {
  return addHours(serviceEndsAt, rules.claimWindowHours[type]);
}

/** Se puede reclamar desde que inicia el servicio hasta que vence la ventana del tipo de reclamo. */
export function canOpenClaim(
  booking: Booking,
  type: ClaimType,
  now: Date,
  rules: BusinessRules,
): Result<void> {
  const { status, startsAt, endsAt } = booking.props;
  const paid = status === 'confirmed' || status === 'completed';
  if (!paid || now < startsAt || now > claimDeadline(type, endsAt, rules)) {
    return fail('claim_window_closed', 'La ventana para reclamar ya cerró');
  }
  return ok(undefined);
}
