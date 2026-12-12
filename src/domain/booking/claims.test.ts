import { describe, expect, it } from 'vitest';
import { DEFAULT_BUSINESS_RULES } from '../rules/business-rules';
import { aBooking, daysFromNow, hoursFromNow, NOW } from '../../../tests/support/builders';
import { canOpenClaim, claimDeadline } from './claims';

const RULES = DEFAULT_BUSINESS_RULES;

describe('reclamaciones', () => {
  const booking = aBooking({ status: 'confirmed', startsAt: hoursFromNow(-4) }); // terminó hace 1 h
  const endsAt = booking.props.endsAt;

  it('el incumplimiento se reclama dentro de la hora siguiente al servicio', () => {
    expect(claimDeadline('noncompliance', endsAt, RULES)).toEqual(
      new Date(endsAt.getTime() + 3_600_000),
    );
    expect(
      canOpenClaim(booking, 'noncompliance', new Date(endsAt.getTime() + 30 * 60_000), RULES).ok,
    ).toBe(true);
    expect(
      canOpenClaim(booking, 'noncompliance', new Date(endsAt.getTime() + 61 * 60_000), RULES).ok,
    ).toBe(false);
  });

  it('salud y daños se reclaman dentro de 24 horas', () => {
    expect(
      canOpenClaim(booking, 'health', new Date(endsAt.getTime() + 23 * 3_600_000), RULES).ok,
    ).toBe(true);
    expect(
      canOpenClaim(booking, 'damage', new Date(endsAt.getTime() + 25 * 3_600_000), RULES).ok,
    ).toBe(false);
  });

  it('no se puede reclamar antes de que empiece el servicio ni una reserva sin pago', () => {
    const future = aBooking({ status: 'confirmed', startsAt: daysFromNow(3) });
    expect(canOpenClaim(future, 'noncompliance', NOW, RULES).ok).toBe(false);
    const unpaid = aBooking({ status: 'accepted', startsAt: hoursFromNow(-4) });
    expect(canOpenClaim(unpaid, 'noncompliance', NOW, RULES).ok).toBe(false);
  });
});
