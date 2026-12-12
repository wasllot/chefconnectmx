import { Booking, type BookingProps } from '@/domain/booking/booking';
import { Money } from '@/domain/shared/money';
import {
  asId,
  type AllyId,
  type BookingId,
  type PackageId,
  type UserId,
  type ZoneId,
} from '@/domain/shared/types';

/** "Ahora" fijo para pruebas deterministas: domingo 10 de enero de 2027, 12:00 hora de México. */
export const NOW = new Date('2027-01-10T18:00:00.000Z');

export const hoursFromNow = (hours: number, from: Date = NOW): Date =>
  new Date(from.getTime() + hours * 3_600_000);
export const daysFromNow = (days: number, from: Date = NOW): Date => hoursFromNow(days * 24, from);

export const IDS = {
  diner: asId<'UserId'>('00000000-0000-4000-8000-0000000000d1') as UserId,
  ally: asId<'AllyId'>('00000000-0000-4000-8000-0000000000a1') as AllyId,
  package: asId<'PackageId'>('00000000-0000-4000-8000-0000000000b1') as PackageId,
  zone: asId<'ZoneId'>('00000000-0000-4000-8000-0000000000c1') as ZoneId,
  booking: asId<'BookingId'>('00000000-0000-4000-8000-0000000000e1') as BookingId,
};

/** Reserva con valores razonables: 4 comensales × $1,250 = $5,000; comisión 18% = $900. */
export function aBooking(overrides: Partial<BookingProps> = {}): Booking {
  const startsAt = overrides.startsAt ?? daysFromNow(30);
  const defaults: BookingProps = {
    id: IDS.booking,
    folio: 'CCMX-TEST0001',
    dinerId: IDS.diner,
    allyId: IDS.ally,
    packageId: IDS.package,
    zoneId: IDS.zone,
    startsAt,
    endsAt: new Date(startsAt.getTime() + 3 * 3_600_000),
    address: 'Calle Mar 12, Sayulita',
    guests: 4,
    selections: [],
    dietaryRestrictions: null,
    hasHealthRestrictions: false,
    sensitiveDataConsentAt: null,
    notes: null,
    invoice: null,
    termsVersion: 'terms-test',
    termsAcceptedAt: hoursFromNow(-24 * 6),
    pricePerPerson: Money.pesos(1250),
    total: Money.pesos(5000),
    commission: Money.pesos(900),
    allyPayout: Money.pesos(4100),
    status: 'confirmed',
    acceptanceDeadline: hoursFromNow(-24 * 5),
    paymentDeadline: hoursFromNow(-24 * 4),
    nonRefundable: false,
    checkoutUrl: null,
    rejectionReason: null,
    cancelledAt: null,
    cancelledBy: null,
    cancellation: null,
    rescheduleUntil: null,
    reminderSentAt: null,
    acceptedAt: hoursFromNow(-24 * 5),
    paidAt: hoursFromNow(-24 * 4),
    completedAt: null,
    settledAt: null,
    createdAt: hoursFromNow(-24 * 6),
    updatedAt: hoursFromNow(-24 * 4),
    version: 1,
    allergens: [],
    allergySeverity: 'none',
    allergiesConfirmedAt: null,
    attendanceConfirmedAt: null,
    onTheWayAt: null,
    startedAt: null,
    finishedAt: null,
  };
  return Booking.rehydrate({ ...defaults, ...overrides });
}

/** Generador pseudoaleatorio determinista (LCG) para pruebas de propiedades sin dependencias. */
export function seededRandom(seed: number): () => number {
  let state = seed >>> 0;
  return () => {
    state = (Math.imul(state, 1664525) + 1013904223) >>> 0;
    return state / 0x1_0000_0000;
  };
}
