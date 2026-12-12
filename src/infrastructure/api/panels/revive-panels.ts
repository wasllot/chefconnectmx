import type {
  AdminAllyRow,
  AdminBookingRow,
  AdminClaimRow,
  AdminOverview,
  AdminPayoutRow,
  AdminRefundRow,
  AdminReviewRow,
  AdminTable,
  AdminTables,
  AdminUserRow,
  AllyBookingItem,
  AllyCalendar,
  AllyEarnings,
  AllyPanelSummary,
  AllyReviews,
  AllyStats,
  AllyToday,
  AuditRow,
  BookingTimeline,
  Kpis,
  Page,
  PanelActor,
  QueueItem,
  WorkQueue,
} from '@/application/read-models/panels';
import { ApiError } from '../api-client';
import {
  reviveAllergens,
  reviveAllergySeverity,
  toDate,
  toDateOrNull,
  toMoney,
  type Json,
} from '../revive';

/**
 * Reconstrucción de las respuestas de `/panel/*` (docs/API-PANELS.md): fechas ISO → `Date`, centavos → `Money`. Una
 * fecha o un monto fuera de contrato lanza `ApiError('invalid_response')`: nunca se redondea ni se adivina.
 */

type Raw = Readonly<Record<string, unknown>>;

const isRecord = (value: unknown): value is Raw =>
  typeof value === 'object' && value !== null && !Array.isArray(value);

const record = (value: unknown, what: string): Raw => {
  if (isRecord(value)) return value;
  throw new ApiError('invalid_response', `Respuesta de paneles fuera de contrato: ${what}`);
};

const list = <T>(value: unknown, what: string, revive: (item: unknown) => T): T[] => {
  if (!Array.isArray(value)) {
    throw new ApiError('invalid_response', `Respuesta de paneles fuera de contrato: ${what}`);
  }
  return value.map(revive);
};

/** Número de la API (tasa, minutos, calificación); `null` se respeta. Un decimal exacto puede llegar sin fracción. */
const num = (value: unknown): number => (typeof value === 'number' ? value : Number(value ?? 0));
const numOrNull = (value: unknown): number | null =>
  value === null || value === undefined ? null : num(value);

export function revivePanelActor(raw: unknown): PanelActor | null {
  if (raw === null || raw === undefined) return null;
  const r = record(raw, 'actor');
  return {
    id: String(r['id']),
    fullName: String(r['fullName'] ?? ''),
    role: r['role'] as PanelActor['role'],
  };
}

export function reviveKpis(raw: Json<Kpis>): Kpis {
  return {
    ...raw,
    acceptanceRate: numOrNull(raw.acceptanceRate),
    avgResponseMinutes: numOrNull(raw.avgResponseMinutes),
    claimsPer100: numOrNull(raw.claimsPer100),
    averageRating: numOrNull(raw.averageRating),
    gmv: toMoney(raw.gmv, 'kpis.gmv'),
    commission: toMoney(raw.commission, 'kpis.commission'),
    refundsAmount: toMoney(raw.refundsAmount, 'kpis.refundsAmount'),
  };
}

export function reviveOverview(raw: Json<AdminOverview>): AdminOverview {
  return {
    range: raw.range,
    previousRange: raw.previousRange,
    current: reviveKpis(raw.current),
    previous: reviveKpis(raw.previous),
    byZone: raw.byZone.map((zone) => ({ ...zone, gmv: toMoney(zone.gmv, 'byZone.gmv') })),
    byAllyType: raw.byAllyType.map((row) => ({
      ...row,
      gmv: toMoney(row.gmv, 'byAllyType.gmv'),
    })),
    supply: raw.supply,
  };
}

export function reviveQueue(raw: Json<WorkQueue>): WorkQueue {
  return {
    counts: raw.counts,
    items: raw.items.map((item): QueueItem => ({
      ...item,
      amount: item.amount === null ? null : toMoney(item.amount, 'queue.amount'),
      since: toDate(item.since, 'queue.since'),
      ageHours: num(item.ageHours),
      // Solo `attendance_unconfirmed` lo trae; una API anterior que no lo mande equivale a `null`.
      startsAt: toDateOrNull(item.startsAt ?? null, 'queue.startsAt'),
    })),
  };
}

export function reviveAllySummary(raw: Json<AllyPanelSummary>): AllyPanelSummary {
  return { ...raw, publishedAt: toDateOrNull(raw.publishedAt, 'allySummary.publishedAt') };
}

// ---- Tablas ---------------------------------------------------------------------------------------

const bookingRow = (raw: Json<AdminBookingRow>): AdminBookingRow => ({
  ...raw,
  createdAt: toDate(raw.createdAt, 'booking.createdAt'),
  startsAt: toDate(raw.startsAt, 'booking.startsAt'),
  endsAt: toDate(raw.endsAt, 'booking.endsAt'),
  acceptanceDeadline: toDate(raw.acceptanceDeadline, 'booking.acceptanceDeadline'),
  paymentDeadline: toDateOrNull(raw.paymentDeadline, 'booking.paymentDeadline'),
  paidAt: toDateOrNull(raw.paidAt, 'booking.paidAt'),
  cancelledAt: toDateOrNull(raw.cancelledAt, 'booking.cancelledAt'),
  total: toMoney(raw.total, 'booking.total'),
  commission: toMoney(raw.commission, 'booking.commission'),
  allyPayout: toMoney(raw.allyPayout, 'booking.allyPayout'),
});

const allyRow = (raw: Json<AdminAllyRow>): AdminAllyRow => ({
  ...raw,
  publishedAt: toDateOrNull(raw.publishedAt, 'ally.publishedAt'),
  approvedAt: toDateOrNull(raw.approvedAt, 'ally.approvedAt'),
  createdAt: toDate(raw.createdAt, 'ally.createdAt'),
  rating: numOrNull(raw.rating),
  acceptanceRate: numOrNull(raw.acceptanceRate),
});

const userRow = (raw: Json<AdminUserRow>): AdminUserRow => ({
  ...raw,
  createdAt: toDate(raw.createdAt, 'user.createdAt'),
});

const refundRow = (raw: Json<AdminRefundRow>): AdminRefundRow => ({
  ...raw,
  amount: toMoney(raw.amount, 'refund.amount'),
  allyCharge: toMoney(raw.allyCharge, 'refund.allyCharge'),
  createdAt: toDate(raw.createdAt, 'refund.createdAt'),
  executedAt: toDateOrNull(raw.executedAt, 'refund.executedAt'),
});

const payoutRow = (raw: Json<AdminPayoutRow>): AdminPayoutRow => ({
  ...raw,
  amount: toMoney(raw.amount, 'payout.amount'),
  paidAt: toDate(raw.paidAt, 'payout.paidAt'),
  createdAt: toDate(raw.createdAt, 'payout.createdAt'),
});

const claimRow = (raw: Json<AdminClaimRow>): AdminClaimRow => ({
  ...raw,
  createdAt: toDate(raw.createdAt, 'claim.createdAt'),
  resolvedAt: toDateOrNull(raw.resolvedAt, 'claim.resolvedAt'),
});

const reviewRow = (raw: Json<AdminReviewRow>): AdminReviewRow => ({
  ...raw,
  createdAt: toDate(raw.createdAt, 'review.createdAt'),
});

const auditRow = (raw: unknown): AuditRow => {
  const r = record(raw, 'audit');
  return {
    id: num(r['id']),
    actor: revivePanelActor(r['actor']),
    action: String(r['action']),
    entity: String(r['entity']),
    entityId: r['entityId'] === null || r['entityId'] === undefined ? null : String(r['entityId']),
    detail: isRecord(r['detail']) ? r['detail'] : {},
    createdAt: toDate(r['createdAt'], 'audit.createdAt'),
  };
};

const ROW_REVIVERS: { readonly [T in AdminTable]: (raw: never) => AdminTables[T] } = {
  bookings: bookingRow,
  allies: allyRow,
  users: userRow,
  refunds: refundRow,
  payouts: payoutRow,
  claims: claimRow,
  reviews: reviewRow,
  audit: auditRow,
};

export function revivePage<T extends AdminTable>(table: T, raw: unknown): Page<AdminTables[T]> {
  const r = record(raw, `${table}.page`);
  const revive = ROW_REVIVERS[table] as (row: unknown) => AdminTables[T];
  return {
    items: list(r['items'], `${table}.items`, revive),
    total: num(r['total']),
    page: num(r['page'] ?? 1),
    perPage: num(r['perPage'] ?? 25),
  };
}

export function reviveTimeline(raw: unknown): BookingTimeline {
  const r = record(raw, 'timeline');
  const booking = record(r['booking'], 'timeline.booking');
  return {
    booking: {
      id: String(booking['id']),
      folio: String(booking['folio']),
      status: booking['status'] as BookingTimeline['booking']['status'],
    },
    events: list(r['events'], 'timeline.events', (event) => {
      const e = record(event, 'timeline.event');
      return {
        at: toDate(e['at'], 'timeline.at'),
        kind: String(e['kind']),
        actor: revivePanelActor(e['actor']),
        detail: isRecord(e['detail']) ? e['detail'] : {},
      };
    }),
  };
}

// ---- Aliado ---------------------------------------------------------------------------------------

/**
 * Una reserva vista por su aliado. Los campos de operación (F5) se toleran ausentes en una API anterior (sin alergias, sin
 * platillos, sin check-in); si llegan, deben cumplir el contrato.
 */
export const reviveAllyBookingItem = (raw: Json<AllyBookingItem>): AllyBookingItem => {
  const r = raw as unknown as Raw;
  return {
    ...raw,
    startsAt: toDate(raw.startsAt, 'item.startsAt'),
    endsAt: toDate(raw.endsAt, 'item.endsAt'),
    acceptanceDeadline: toDate(raw.acceptanceDeadline, 'item.acceptanceDeadline'),
    paymentDeadline: toDateOrNull(raw.paymentDeadline, 'item.paymentDeadline'),
    total: toMoney(raw.total, 'item.total'),
    allyPayout: toMoney(raw.allyPayout, 'item.allyPayout'),
    dinerLocale: r['dinerLocale'] === 'en' ? 'en' : 'es',
    notes: typeof r['notes'] === 'string' ? r['notes'] : null,
    dishes:
      r['dishes'] === undefined
        ? []
        : list(r['dishes'], 'item.dishes', (dish) => {
            const d = record(dish, 'item.dish');
            const course = record(d['courseName'], 'item.dish.courseName');
            const name = record(d['dishName'], 'item.dish.dishName');
            return {
              courseName: { es: String(course['es'] ?? ''), en: String(course['en'] ?? '') },
              dishName: { es: String(name['es'] ?? ''), en: String(name['en'] ?? '') },
            };
          }),
    allergens: reviveAllergens(r['allergens'], 'item.allergens'),
    allergySeverity: reviveAllergySeverity(r['allergySeverity'], 'item.allergySeverity'),
    allergiesConfirmedAt: toDateOrNull(r['allergiesConfirmedAt'], 'item.allergiesConfirmedAt'),
    attendanceConfirmedAt: toDateOrNull(r['attendanceConfirmedAt'], 'item.attendanceConfirmedAt'),
    onTheWayAt: toDateOrNull(r['onTheWayAt'], 'item.onTheWayAt'),
    startedAt: toDateOrNull(r['startedAt'], 'item.startedAt'),
    finishedAt: toDateOrNull(r['finishedAt'], 'item.finishedAt'),
    rejectionReason: typeof r['rejectionReason'] === 'string' ? r['rejectionReason'] : null,
  };
};
const allyBookingItem = reviveAllyBookingItem;

export function reviveAllyToday(raw: Json<AllyToday>): AllyToday {
  return {
    ...raw,
    pending: raw.pending.map(allyBookingItem),
    awaitingPayment: raw.awaitingPayment.map(allyBookingItem),
    upcoming: raw.upcoming.map(allyBookingItem),
  };
}

export function reviveAllyCalendar(raw: Json<AllyCalendar>): AllyCalendar {
  return {
    ...raw,
    events: raw.events.map((event) => ({
      ...event,
      startsAt: toDate(event.startsAt, 'calendar.startsAt'),
      endsAt: toDate(event.endsAt, 'calendar.endsAt'),
    })),
  };
}

export function reviveAllyEarnings(raw: Json<AllyEarnings>): AllyEarnings {
  const s = raw.summary;
  return {
    payoutDelayHours: raw.payoutDelayHours,
    summary: {
      gross: toMoney(s.gross, 'summary.gross'),
      commission: toMoney(s.commission, 'summary.commission'),
      allyPayout: toMoney(s.allyPayout, 'summary.allyPayout'),
      pendingCharges: toMoney(s.pendingCharges, 'summary.pendingCharges'),
      paid: toMoney(s.paid, 'summary.paid'),
      pending: toMoney(s.pending, 'summary.pending'),
      nextPayoutAt: toDateOrNull(s.nextPayoutAt, 'summary.nextPayoutAt'),
    },
    items: raw.items.map((item) => ({
      ...item,
      startsAt: toDate(item.startsAt, 'earnings.startsAt'),
      endsAt: toDate(item.endsAt, 'earnings.endsAt'),
      total: toMoney(item.total, 'earnings.total'),
      commission: toMoney(item.commission, 'earnings.commission'),
      allyPayout: toMoney(item.allyPayout, 'earnings.allyPayout'),
      estimatedPayoutAt: toDateOrNull(item.estimatedPayoutAt, 'earnings.estimatedPayoutAt'),
      paidAt: toDateOrNull(item.paidAt, 'earnings.paidAt'),
    })),
    charges: raw.charges.map((charge) => ({
      ...charge,
      amount: toMoney(charge.amount, 'charges.amount'),
      createdAt: toDate(charge.createdAt, 'charges.createdAt'),
    })),
    payouts: raw.payouts.map((payout) => ({
      ...payout,
      amount: toMoney(payout.amount, 'payouts.amount'),
      paidAt: toDate(payout.paidAt, 'payouts.paidAt'),
    })),
  };
}

export function reviveAllyStats(raw: Json<AllyStats>): AllyStats {
  return {
    ...raw,
    acceptanceRate: numOrNull(raw.acceptanceRate),
    avgResponseMinutes: numOrNull(raw.avgResponseMinutes),
    rating: { average: numOrNull(raw.rating.average), count: num(raw.rating.count) },
    earnings: toMoney(raw.earnings, 'stats.earnings'),
    benchmark: {
      acceptanceRate: numOrNull(raw.benchmark.acceptanceRate),
      avgResponseMinutes: numOrNull(raw.benchmark.avgResponseMinutes),
      averageRating: numOrNull(raw.benchmark.averageRating),
    },
  };
}

export function reviveAllyReviews(raw: Json<AllyReviews>): AllyReviews {
  return {
    ...raw,
    items: raw.items.map((review) => ({
      ...review,
      createdAt: toDate(review.createdAt, 'review.createdAt'),
    })),
    summary: { ...raw.summary, average: numOrNull(raw.summary.average) },
  };
}
