import type {
  AllyApplicationView,
  ClaimView,
  DuePayoutGroup,
  PaymentAnomalyView,
  RefundView,
} from '@/application/read-models/admin';
import type { BookingView } from '@/application/read-models/booking-view';
import type {
  AllyListItem,
  AllyProfileView,
  PackageView,
  ReviewView,
} from '@/application/read-models/catalog';
import type { StudioView } from '@/application/ports/studio';
import type { DevOutboxMessage } from '@/application/ports/dev-tools';
import type { CancelBookingOutput, RegisterPayoutOutput } from '@/application/use-cases';
import { Booking, type BookingProps } from '@/domain/booking/booking';
import type {
  CancellationOutcome,
  RefundOutcome,
  RescheduleOutcome,
} from '@/domain/booking/cancellation';
import {
  isAllergen,
  isAllergySeverity,
  normalizeAllergens,
  type Allergen,
  type AllergySeverity,
} from '@/domain/booking/operations';
import { normalizeInclusions } from '@/domain/catalog/package-inclusions';
import type { PriceTier } from '@/domain/pricing/price-tier';
import { Money } from '@/domain/shared/money';
import { ApiError } from './api-client';

/**
 * Forma JSON de un tipo del dominio (reglas de «Serialización» de docs/API.md): `Date` → cadena ISO‑8601 y
 * `Money` → entero en centavos; todo lo demás igual. Cada reviver recibe esa forma y devuelve el tipo real.
 */
export type Json<T> = T extends Date
  ? string
  : T extends Money
    ? number
    : T extends string
      ? T
      : T extends readonly (infer U)[]
        ? readonly Json<U>[]
        : T extends object
          ? { readonly [K in keyof T]: Json<T[K]> }
          : T;

const invalid = (what: string, value: unknown): never => {
  throw new ApiError(
    'invalid_response',
    `Respuesta de la API fuera de contrato: ${what} (${JSON.stringify(value)})`,
  );
};

/** `Date` desde una cadena ISO‑8601. Cualquier otra cosa rompe el contrato. */
export function toDate(value: unknown, what = 'fecha'): Date {
  if (typeof value === 'string') {
    const date = new Date(value);
    if (!Number.isNaN(date.getTime())) return date;
  }
  return invalid(what, value);
}

export const toDateOrNull = (value: unknown, what = 'fecha'): Date | null =>
  value === null || value === undefined ? null : toDate(value, what);

/** `Money` desde centavos enteros. Un decimal (¿pesos?) o una cadena rompe el contrato: nunca se redondea en silencio. */
export function toMoney(value: unknown, what = 'monto'): Money {
  if (typeof value === 'number' && Number.isSafeInteger(value)) return Money.fromCents(value);
  return invalid(`${what} debe ser un entero en centavos`, value);
}

// ---- Reservas ---------------------------------------------------------------------------------

/** Una tabla de la base guarda el desglose como `refundCents`…; la API puede mandar `refund` o `refundCents`. */
const centsOf = (raw: Readonly<Record<string, unknown>>, key: string): Money =>
  toMoney(raw[key] ?? raw[`${key}Cents`], `cancellation.${key}`);

export function reviveRefundOutcome(raw: Json<RefundOutcome>): RefundOutcome {
  const record = raw as unknown as Readonly<Record<string, unknown>>;
  return {
    kind: 'refund',
    party: raw.party,
    tier: raw.tier,
    refund: centsOf(record, 'refund'),
    retained: centsOf(record, 'retained'),
    commission: centsOf(record, 'commission'),
    allyPayout: centsOf(record, 'allyPayout'),
    allyCharge: centsOf(record, 'allyCharge'),
    gatewayFeeBearer: raw.gatewayFeeBearer,
    offerAlternativeAlly: raw.offerAlternativeAlly,
  };
}

/** Resultado de cancelar: con reembolso, con reprogramación sin costo (fuerza mayor) o sin cargo. */
export function reviveCancellationOutcome(raw: Json<CancellationOutcome>): CancellationOutcome {
  switch (raw.kind) {
    case 'refund':
      return reviveRefundOutcome(raw);
    case 'reschedule':
      return {
        kind: 'reschedule',
        rescheduleUntil: toDate(raw.rescheduleUntil, 'outcome.rescheduleUntil'),
      } satisfies RescheduleOutcome;
    case 'no_charge':
      return { kind: 'no_charge' };
    default:
      return invalid('outcome.kind desconocido', raw);
  }
}

export function reviveCancelOutput(raw: Json<CancelBookingOutput>): CancelBookingOutput {
  return { outcome: reviveCancellationOutcome(raw.outcome), status: raw.status };
}

export type BookingDto = Json<BookingProps>;

export function reviveBookingProps(dto: BookingDto): BookingProps {
  return {
    ...dto,
    startsAt: toDate(dto.startsAt, 'booking.startsAt'),
    endsAt: toDate(dto.endsAt, 'booking.endsAt'),
    sensitiveDataConsentAt: toDateOrNull(
      dto.sensitiveDataConsentAt,
      'booking.sensitiveDataConsentAt',
    ),
    termsAcceptedAt: toDate(dto.termsAcceptedAt, 'booking.termsAcceptedAt'),
    pricePerPerson: toMoney(dto.pricePerPerson, 'booking.pricePerPerson'),
    total: toMoney(dto.total, 'booking.total'),
    commission: toMoney(dto.commission, 'booking.commission'),
    allyPayout: toMoney(dto.allyPayout, 'booking.allyPayout'),
    acceptanceDeadline: toDate(dto.acceptanceDeadline, 'booking.acceptanceDeadline'),
    paymentDeadline: toDateOrNull(dto.paymentDeadline, 'booking.paymentDeadline'),
    cancelledAt: toDateOrNull(dto.cancelledAt, 'booking.cancelledAt'),
    cancellation: dto.cancellation ? reviveRefundOutcome(dto.cancellation) : null,
    rescheduleUntil: toDateOrNull(dto.rescheduleUntil, 'booking.rescheduleUntil'),
    reminderSentAt: toDateOrNull(dto.reminderSentAt, 'booking.reminderSentAt'),
    acceptedAt: toDateOrNull(dto.acceptedAt, 'booking.acceptedAt'),
    paidAt: toDateOrNull(dto.paidAt, 'booking.paidAt'),
    completedAt: toDateOrNull(dto.completedAt, 'booking.completedAt'),
    settledAt: toDateOrNull(dto.settledAt, 'booking.settledAt'),
    createdAt: toDate(dto.createdAt, 'booking.createdAt'),
    updatedAt: toDate(dto.updatedAt, 'booking.updatedAt'),
    // Operación (F5): una API anterior no manda estas claves; se leen como "sin alergias ni check-in".
    allergens: reviveAllergens(dto.allergens, 'booking.allergens'),
    allergySeverity: reviveAllergySeverity(dto.allergySeverity, 'booking.allergySeverity'),
    allergiesConfirmedAt: toDateOrNull(dto.allergiesConfirmedAt, 'booking.allergiesConfirmedAt'),
    attendanceConfirmedAt: toDateOrNull(dto.attendanceConfirmedAt, 'booking.attendanceConfirmedAt'),
    onTheWayAt: toDateOrNull(dto.onTheWayAt, 'booking.onTheWayAt'),
    startedAt: toDateOrNull(dto.startedAt, 'booking.startedAt'),
    finishedAt: toDateOrNull(dto.finishedAt, 'booking.finishedAt'),
  };
}

/** Alérgenos de la API: lista de códigos conocidos. Un código desconocido rompe el contrato. */
export function reviveAllergens(value: unknown, what = 'allergens'): Allergen[] {
  if (value === undefined || value === null) return [];
  if (!Array.isArray(value) || !value.every(isAllergen)) return invalid(what, value);
  return normalizeAllergens(value);
}

export function reviveAllergySeverity(value: unknown, what = 'allergySeverity'): AllergySeverity {
  if (value === undefined || value === null) return 'none';
  return isAllergySeverity(value) ? value : invalid(what, value);
}

export const reviveBooking = (dto: BookingDto): Booking =>
  Booking.rehydrate(reviveBookingProps(dto));

export type BookingViewDto = Json<Omit<BookingView, 'booking'>> & { readonly booking: BookingDto };

export const reviveBookingView = (dto: BookingViewDto): BookingView => ({
  ...dto,
  booking: reviveBooking(dto.booking),
});

// ---- Catálogo ---------------------------------------------------------------------------------

const reviveTier = (tier: Json<PriceTier>): PriceTier => ({
  ...tier,
  pricePerPerson: toMoney(tier.pricePerPerson, 'tier.pricePerPerson'),
});

export const reviveAllyListItem = (dto: Json<AllyListItem>): AllyListItem => ({
  ...dto,
  priceRange: dto.priceRange
    ? {
        from: toMoney(dto.priceRange.from, 'priceRange.from'),
        to: toMoney(dto.priceRange.to, 'priceRange.to'),
      }
    : null,
  // Una API anterior no lo manda: sin total estimado.
  guestEstimate: dto.guestEstimate
    ? {
        guests: dto.guestEstimate.guests,
        from: toMoney(dto.guestEstimate.from, 'guestEstimate.from'),
        to: toMoney(dto.guestEstimate.to, 'guestEstimate.to'),
      }
    : null,
});

/** Lista completa y ordenada de «qué incluye» (una API anterior no la manda: todo cuenta como no incluido). */
const reviveInclusions = (raw: unknown) =>
  normalizeInclusions(
    Array.isArray(raw)
      ? raw.filter(
          (entry): entry is { item: string; included: boolean } =>
            typeof entry === 'object' &&
            entry !== null &&
            typeof (entry as { item?: unknown }).item === 'string',
        )
      : [],
  );

const revivePackageView = (dto: Json<PackageView>): PackageView => ({
  ...dto,
  tiers: dto.tiers.map(reviveTier),
  inclusions: reviveInclusions(dto.inclusions),
  inclusionsNote: dto.inclusionsNote ?? null,
});

const reviveReviewView = (dto: Json<ReviewView>): ReviewView => ({
  ...dto,
  createdAt: toDate(dto.createdAt, 'review.createdAt'),
});

export const reviveAllyProfileView = (dto: Json<AllyProfileView>): AllyProfileView => ({
  ...reviveAllyListItem(dto),
  bio: dto.bio,
  experienceYears: dto.experienceYears,
  languages: dto.languages,
  galleryPaths: dto.galleryPaths,
  packages: dto.packages.map(revivePackageView),
  reviews: dto.reviews.map(reviveReviewView),
  verification: {
    reviewedAt: toDateOrNull(dto.verification?.reviewedAt, 'verification.reviewedAt'),
    checks: dto.verification?.checks ?? [],
  },
});

export const revivePublicSlug = (dto: { type: string; slug: string; updatedAt: string }) => ({
  type: dto.type as AllyListItem['type'],
  slug: dto.slug,
  updatedAt: toDate(dto.updatedAt, 'slug.updatedAt'),
});

// ---- Panel del aliado -------------------------------------------------------------------------

export const reviveStudioView = (dto: Json<StudioView>): StudioView => ({
  ...dto,
  publishedAt: toDateOrNull(dto.publishedAt, 'studio.publishedAt'),
  packages: (dto.packages ?? []).map((pkg) => ({
    ...pkg,
    inclusions: reviveInclusions(pkg.inclusions),
    inclusionsNote: pkg.inclusionsNote ?? { es: '', en: '' },
  })),
  guidelines: dto.guidelines.map((g) => ({
    ...g,
    suggestedMin: toMoney(g.suggestedMin, 'guideline.suggestedMin'),
    suggestedMax: toMoney(g.suggestedMax, 'guideline.suggestedMax'),
  })),
});

// ---- Administración ---------------------------------------------------------------------------

export const reviveApplicationView = (dto: Json<AllyApplicationView>): AllyApplicationView => ({
  ...dto,
  createdAt: toDate(dto.createdAt, 'application.createdAt'),
});

export const reviveRefundView = (dto: Json<RefundView>): RefundView => ({
  ...dto,
  amount: toMoney(dto.amount, 'refund.amount'),
  allyCharge: toMoney(dto.allyCharge, 'refund.allyCharge'),
  createdAt: toDate(dto.createdAt, 'refund.createdAt'),
});

export const revivePaymentAnomalyView = (dto: Json<PaymentAnomalyView>): PaymentAnomalyView => ({
  ...dto,
  amount: toMoney(dto.amount, 'anomaly.amount'),
  bookingTotal: toMoney(dto.bookingTotal, 'anomaly.bookingTotal'),
  createdAt: toDate(dto.createdAt, 'anomaly.createdAt'),
});

export const reviveClaimView = (dto: Json<ClaimView>): ClaimView => ({
  ...dto,
  createdAt: toDate(dto.createdAt, 'claim.createdAt'),
});

export const reviveDuePayoutGroup = (dto: Json<DuePayoutGroup>): DuePayoutGroup => ({
  ...dto,
  gross: toMoney(dto.gross, 'payout.gross'),
  pendingCharges: toMoney(dto.pendingCharges, 'payout.pendingCharges'),
  bookings: dto.bookings.map((b) => ({
    ...b,
    endedAt: toDate(b.endedAt, 'payout.booking.endedAt'),
    allyPayout: toMoney(b.allyPayout, 'payout.booking.allyPayout'),
  })),
});

export const reviveRegisterPayoutOutput = (
  dto: Json<RegisterPayoutOutput>,
): RegisterPayoutOutput => ({
  payoutId: dto.payoutId,
  gross: toMoney(dto.gross, 'payout.gross'),
  deductions: toMoney(dto.deductions, 'payout.deductions'),
  net: toMoney(dto.net, 'payout.net'),
});

// ---- Desarrollo -------------------------------------------------------------------------------

export const reviveOutboxMessage = (dto: {
  to: string;
  subject: string;
  text: string;
  html: string;
  createdAt: string;
}): DevOutboxMessage => ({
  to: dto.to,
  subject: dto.subject,
  text: dto.text,
  html: dto.html,
  createdAt: toDate(dto.createdAt, 'outbox.createdAt'),
});
