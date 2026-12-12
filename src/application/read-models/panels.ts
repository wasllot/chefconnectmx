import type { AllyStatus } from '@/domain/ally/ally-profile';
import type { AllyType } from '@/domain/ally/ally-type';
import type { BookingStatus } from '@/domain/booking/booking';
import type { ClaimType } from '@/domain/booking/claims';
import type { Allergen, AllergySeverity } from '@/domain/booking/operations';
import type { Money } from '@/domain/shared/money';
import type { Result } from '@/domain/shared/result';
import type { Locale, LocalizedText } from '@/domain/shared/types';
import type { UserRole } from '../actor';

/**
 * Lado de lectura de los paneles (administración y aliado) sobre la API de Laravel. El contrato exacto de cada
 * respuesta está en docs/API-PANELS.md; aquí viven los mismos datos con `Money` y `Date` ya reconstruidos.
 */

// ---- Comunes -------------------------------------------------------------------------------------

/** Fechas locales de México `YYYY-MM-DD` (inclusivas). */
export interface DateRangeQuery {
  readonly from?: string | undefined;
  readonly to?: string | undefined;
}

export interface TableQuery extends DateRangeQuery {
  readonly page?: number | undefined;
  readonly perPage?: number | undefined;
  readonly q?: string | undefined;
  readonly sort?: string | undefined;
  readonly dir?: 'asc' | 'desc' | undefined;
  /** Filtros propios de cada tabla (`status`, `type`, `role`…); las listas se mandan separadas por comas. */
  readonly filters?: Readonly<Record<string, string | undefined>>;
}

export interface Page<T> {
  readonly items: readonly T[];
  readonly total: number;
  readonly page: number;
  readonly perPage: number;
}

export interface PanelActor {
  readonly id: string;
  readonly fullName: string;
  readonly role: UserRole;
}

// ---- Administración: resumen y series ------------------------------------------------------------

export interface Kpis {
  readonly requests: number;
  readonly accepted: number;
  readonly paid: number;
  readonly completed: number;
  readonly gmv: Money;
  readonly commission: Money;
  readonly acceptanceRate: number | null;
  readonly avgResponseMinutes: number | null;
  readonly expired: number;
  readonly cancelled: number;
  readonly claims: number;
  readonly claimsPer100: number | null;
  readonly refundsCount: number;
  readonly refundsAmount: Money;
  readonly averageRating: number | null;
  readonly reviews: number;
}

export interface AdminOverview {
  readonly range: { readonly from: string; readonly to: string };
  readonly previousRange: { readonly from: string; readonly to: string };
  readonly current: Kpis;
  readonly previous: Kpis;
  readonly byZone: ReadonlyArray<{
    readonly zoneId: string;
    readonly zoneSlug: string;
    readonly zoneName: string;
    readonly requests: number;
    readonly paid: number;
    readonly gmv: Money;
  }>;
  readonly byAllyType: ReadonlyArray<{
    readonly type: AllyType;
    readonly requests: number;
    readonly paid: number;
    readonly gmv: Money;
  }>;
  readonly supply: {
    readonly approvedAllies: number;
    readonly publishedAllies: number;
    readonly pendingApplications: number;
  };
}

export const TIMESERIES_METRICS = [
  'requests',
  'paid',
  'gmv',
  'commission',
  'completed',
  'cancelled',
  'claims',
] as const;
export type TimeseriesMetric = (typeof TIMESERIES_METRICS)[number];
export const MONEY_METRICS: readonly TimeseriesMetric[] = ['gmv', 'commission'];

export const GRANULARITIES = ['day', 'week', 'month'] as const;
export type Granularity = (typeof GRANULARITIES)[number];

export interface Timeseries {
  readonly metric: TimeseriesMetric;
  readonly granularity: Granularity;
  readonly from: string;
  readonly to: string;
  /** `value` en centavos para `gmv` y `commission`; cuenta para el resto. */
  readonly points: ReadonlyArray<{ readonly bucket: string; readonly value: number }>;
}

// ---- Administración: cola de trabajo -------------------------------------------------------------

export const QUEUE_KINDS = [
  'ally_application',
  'claim',
  'payment_anomaly',
  'refund',
  'payout',
  'attendance_unconfirmed',
] as const;
export type QueueKind = (typeof QUEUE_KINDS)[number];

export interface QueueItem {
  readonly kind: QueueKind;
  readonly id: string;
  readonly reference: string;
  readonly title: string;
  readonly detail: string | null;
  readonly amount: Money | null;
  readonly since: Date;
  readonly ageHours: number;
  readonly slaHours: number;
  readonly overdue: boolean;
  /** Inicio del evento: solo en `attendance_unconfirmed` (`null` en los demás tipos). */
  readonly startsAt: Date | null;
}

export interface WorkQueue {
  readonly items: readonly QueueItem[];
  readonly counts: Readonly<Record<QueueKind, number>>;
}

// ---- Administración: tablas ---------------------------------------------------------------------

export interface AdminBookingRow {
  readonly id: string;
  readonly folio: string;
  readonly status: BookingStatus;
  readonly createdAt: Date;
  readonly startsAt: Date;
  readonly endsAt: Date;
  readonly guests: number;
  readonly total: Money;
  readonly commission: Money;
  readonly allyPayout: Money;
  readonly acceptanceDeadline: Date;
  readonly paymentDeadline: Date | null;
  readonly paidAt: Date | null;
  readonly cancelledAt: Date | null;
  readonly cancelledBy: 'diner' | 'ally' | null;
  readonly diner: { readonly id: string; readonly fullName: string; readonly email: string };
  readonly ally: {
    readonly id: string;
    readonly displayName: string;
    readonly slug: string;
    readonly type: AllyType;
  };
  readonly package: { readonly id: string; readonly name: LocalizedText };
  readonly zone: { readonly id: string; readonly slug: string; readonly name: string };
  readonly hasOpenClaim: boolean;
  readonly hasReview: boolean;
}

export interface AdminAllyRow {
  readonly allyId: string;
  readonly userId: string;
  readonly displayName: string;
  readonly slug: string;
  readonly type: AllyType;
  readonly status: AllyStatus;
  readonly published: boolean;
  readonly publishedAt: Date | null;
  readonly approvedAt: Date | null;
  readonly createdAt: Date;
  readonly email: string;
  readonly phone: string;
  readonly warnings: number;
  readonly zones: readonly string[];
  readonly hasPayoutAccount: boolean;
  readonly rating: number | null;
  readonly reviews: number;
  readonly requests: number;
  readonly completed: number;
  readonly acceptanceRate: number | null;
}

export interface AdminUserRow {
  readonly id: string;
  readonly fullName: string;
  readonly email: string;
  readonly phone: string;
  readonly role: UserRole;
  readonly locale: Locale;
  readonly emailVerified: boolean;
  readonly createdAt: Date;
  readonly allyId: string | null;
  readonly bookings: number;
}

export type RefundStatus = 'pending' | 'executed' | 'failed';

export interface AdminRefundRow {
  readonly id: string;
  readonly bookingId: string;
  readonly folio: string;
  readonly dinerName: string;
  readonly allyName: string;
  readonly paymentId: string | null;
  readonly amount: Money;
  readonly allyCharge: Money;
  readonly reason: string;
  readonly status: RefundStatus;
  readonly cancelledBy: 'diner' | 'ally' | null;
  readonly gatewayFeeBorneBy: 'diner' | 'ally' | 'platform' | null;
  readonly createdAt: Date;
  readonly executedAt: Date | null;
  readonly executedByName: string | null;
}

export interface AdminPayoutRow {
  readonly id: string;
  readonly allyId: string;
  readonly allyName: string;
  readonly amount: Money;
  readonly paidAt: Date;
  readonly transferReference: string;
  readonly folios: readonly string[];
  readonly registeredByName: string | null;
  readonly createdAt: Date;
}

export interface AdminClaimRow {
  readonly id: string;
  readonly bookingId: string;
  readonly folio: string;
  readonly type: ClaimType;
  readonly status: 'open' | 'resolved';
  readonly description: string;
  readonly resolution: string | null;
  readonly openedByName: string;
  readonly allyName: string;
  readonly evidencePaths: readonly string[];
  readonly createdAt: Date;
  readonly resolvedAt: Date | null;
  readonly resolvedByName: string | null;
}

export interface AdminReviewRow {
  readonly id: string;
  readonly bookingId: string;
  readonly folio: string;
  readonly allyId: string;
  readonly allyName: string;
  readonly reviewerName: string;
  readonly rating: number;
  readonly comment: string | null;
  readonly visible: boolean;
  readonly createdAt: Date;
}

export interface AuditRow {
  readonly id: number;
  readonly actor: PanelActor | null;
  readonly action: string;
  readonly entity: string;
  readonly entityId: string | null;
  readonly detail: Readonly<Record<string, unknown>>;
  readonly createdAt: Date;
}

/** Tablas del administrador (y su exportación CSV). */
export interface AdminTables {
  readonly bookings: AdminBookingRow;
  readonly allies: AdminAllyRow;
  readonly users: AdminUserRow;
  readonly refunds: AdminRefundRow;
  readonly payouts: AdminPayoutRow;
  readonly claims: AdminClaimRow;
  readonly reviews: AdminReviewRow;
  readonly audit: AuditRow;
}
export type AdminTable = keyof AdminTables;
export const ADMIN_TABLES: readonly AdminTable[] = [
  'bookings',
  'allies',
  'users',
  'refunds',
  'payouts',
  'claims',
  'reviews',
  'audit',
];

// ---- Administración: línea de tiempo ------------------------------------------------------------

export interface TimelineEvent {
  readonly at: Date;
  /** `booking.requested`, `payment`, `refund.created`, `claim.opened`, `review`, `payout`, `audit`… */
  readonly kind: string;
  readonly actor: PanelActor | null;
  readonly detail: Readonly<Record<string, unknown>>;
}

export interface BookingTimeline {
  readonly booking: { readonly id: string; readonly folio: string; readonly status: BookingStatus };
  readonly events: readonly TimelineEvent[];
}

export interface RoleChange {
  readonly id: string;
  readonly role: UserRole;
  readonly previousRole: UserRole;
}

// ---- Aliado ---------------------------------------------------------------------------------------

/** De quién es un panel de aliado (`GET /panel/ally/summary`): la vista de solo lectura del administrador lo usa en su barra. */
export interface AllyPanelSummary {
  readonly allyId: string;
  readonly displayName: string;
  readonly type: AllyType;
  readonly status: AllyStatus;
  readonly published: boolean;
  readonly publishedAt: Date | null;
}

export interface AllyBookingItem {
  readonly bookingId: string;
  readonly folio: string;
  readonly status: BookingStatus;
  readonly startsAt: Date;
  readonly endsAt: Date;
  readonly guests: number;
  readonly packageName: LocalizedText;
  readonly dinerName: string;
  readonly zoneName: string;
  readonly address: string;
  readonly total: Money;
  readonly allyPayout: Money;
  /** Solo si el comensal dio su consentimiento de datos sensibles (RF-08). */
  readonly dietaryRestrictions: string | null;
  readonly acceptanceDeadline: Date;
  readonly paymentDeadline: Date | null;
  // ---- Detalle para decidir y operar (F5, docs/API-F5-OPERACION.md) ----
  /** Idioma del comensal: las plantillas de rechazo se rellenan en él. */
  readonly dinerLocale: Locale;
  readonly notes: string | null;
  /** Platillos elegidos, en el orden del paquete. */
  readonly dishes: ReadonlyArray<{
    readonly courseName: LocalizedText;
    readonly dishName: LocalizedText;
  }>;
  /** Como `dietaryRestrictions`: solo con consentimiento de datos de salud (si no, `[]` y `none`). */
  readonly allergens: readonly Allergen[];
  readonly allergySeverity: AllergySeverity;
  readonly allergiesConfirmedAt: Date | null;
  readonly attendanceConfirmedAt: Date | null;
  readonly onTheWayAt: Date | null;
  readonly startedAt: Date | null;
  readonly finishedAt: Date | null;
  readonly rejectionReason: string | null;
}

export interface AllyToday {
  readonly allyId: string;
  readonly displayName: string;
  readonly status: AllyStatus;
  readonly published: boolean;
  readonly pending: readonly AllyBookingItem[];
  readonly awaitingPayment: readonly AllyBookingItem[];
  readonly upcoming: readonly AllyBookingItem[];
  readonly tasks: ReadonlyArray<{ readonly key: string }>;
}

export interface CalendarEvent {
  readonly bookingId: string;
  readonly folio: string;
  readonly status: BookingStatus;
  readonly startsAt: Date;
  readonly endsAt: Date;
  readonly guests: number;
  readonly packageName: LocalizedText;
  readonly dinerName: string;
  readonly zoneName: string;
}

export interface AllyCalendar {
  readonly timezone: string;
  readonly events: readonly CalendarEvent[];
  readonly windows: ReadonlyArray<{
    readonly isoWeekday: number;
    readonly start: string;
    readonly end: string;
  }>;
  readonly blockedDates: readonly string[];
}

export const PAYOUT_STATUSES = ['scheduled', 'waiting', 'in_review', 'due', 'paid'] as const;
export type PayoutStatus = (typeof PAYOUT_STATUSES)[number];

export interface EarningsItem {
  readonly bookingId: string;
  readonly folio: string;
  readonly status: BookingStatus;
  readonly startsAt: Date;
  readonly endsAt: Date;
  readonly packageName: LocalizedText;
  readonly guests: number;
  readonly total: Money;
  readonly commission: Money;
  readonly allyPayout: Money;
  readonly payoutStatus: PayoutStatus;
  readonly estimatedPayoutAt: Date | null;
  readonly payoutId: string | null;
  readonly paidAt: Date | null;
}

export interface AllyEarnings {
  readonly payoutDelayHours: number;
  readonly summary: {
    readonly gross: Money;
    readonly commission: Money;
    readonly allyPayout: Money;
    readonly pendingCharges: Money;
    readonly paid: Money;
    readonly pending: Money;
    readonly nextPayoutAt: Date | null;
  };
  readonly items: readonly EarningsItem[];
  readonly charges: ReadonlyArray<{
    readonly refundId: string;
    readonly folio: string;
    readonly amount: Money;
    readonly createdAt: Date;
    readonly settled: boolean;
  }>;
  readonly payouts: ReadonlyArray<{
    readonly id: string;
    readonly amount: Money;
    readonly paidAt: Date;
    readonly transferReference: string;
    readonly folios: readonly string[];
  }>;
}

export interface AllyStats {
  readonly range: { readonly from: string; readonly to: string };
  readonly requests: number;
  readonly accepted: number;
  readonly rejected: number;
  readonly expired: number;
  readonly completed: number;
  readonly cancelledByAlly: number;
  readonly cancelledByDiner: number;
  readonly acceptanceRate: number | null;
  readonly avgResponseMinutes: number | null;
  readonly rating: { readonly average: number | null; readonly count: number };
  readonly earnings: Money;
  readonly benchmark: {
    readonly acceptanceRate: number | null;
    readonly avgResponseMinutes: number | null;
    readonly averageRating: number | null;
  };
  readonly rejectionReasons: ReadonlyArray<{ readonly reason: string; readonly count: number }>;
}

export interface AllyReview {
  readonly id: string;
  readonly folio: string;
  readonly reviewerName: string;
  readonly rating: number;
  readonly comment: string | null;
  readonly visible: boolean;
  readonly createdAt: Date;
}

export interface AllyReviews extends Page<AllyReview> {
  readonly summary: {
    readonly average: number | null;
    readonly count: number;
    readonly distribution: Readonly<Record<'1' | '2' | '3' | '4' | '5', number>>;
  };
}

/** Motivos de rechazo de una solicitud (el aliado elige uno; el texto es obligatorio solo en `other`). */
export const REJECTION_REASONS = [
  'unavailable',
  'location',
  'guests',
  'menu',
  'lead_time',
  'other',
] as const;
export type RejectionReason = (typeof REJECTION_REASONS)[number];

/** Motivo tal como se guarda: `"<código>: <texto>"` (acuerdo 1 de docs/API-PANELS.md). */
export function formatRejectionReason(code: RejectionReason, text: string): string {
  const note = text.trim();
  return note ? `${code}: ${note}` : code;
}

/** Separa un motivo guardado en código y texto (motivos libres de antes cuentan como `other`). */
export function parseRejectionReason(
  stored: string | null,
): { readonly code: RejectionReason; readonly text: string } | null {
  if (!stored) return null;
  const match = /^([a-z_]+)(?::\s*([\s\S]*))?$/.exec(stored.trim());
  const code = REJECTION_REASONS.find((reason) => reason === match?.[1]);
  return code ? { code, text: match?.[2]?.trim() ?? '' } : { code: 'other', text: stored.trim() };
}

// ---- Puerto -------------------------------------------------------------------------------------

export interface AllyScope {
  /** Solo para el administrador: ver el panel de otro aliado. */
  readonly allyId?: string | undefined;
}

/**
 * Lectura de los paneles. Todas las llamadas van con la sesión actual: la API decide quién puede ver qué
 * (administrador o aliado dueño) y responde `forbidden` / `not_found` en los demás casos.
 */
export interface Panels {
  overview(range: DateRangeQuery): Promise<AdminOverview>;
  timeseries(
    metric: TimeseriesMetric,
    range: DateRangeQuery & { readonly granularity?: Granularity },
  ): Promise<Timeseries>;
  queue(): Promise<WorkQueue>;
  table<T extends AdminTable>(table: T, query: TableQuery): Promise<Page<AdminTables[T]>>;
  /** `null` si el folio no existe. */
  timeline(folio: string): Promise<BookingTimeline | null>;
  changeUserRole(userId: string, role: UserRole): Promise<Result<RoleChange>>;

  /** `null` si el aliado no existe (o la cuenta no tiene perfil de aliado). */
  allySummary(scope?: AllyScope): Promise<AllyPanelSummary | null>;
  allyToday(scope?: AllyScope): Promise<AllyToday | null>;
  allyCalendar(range: Required<DateRangeQuery>, scope?: AllyScope): Promise<AllyCalendar | null>;
  allyEarnings(range: DateRangeQuery, scope?: AllyScope): Promise<AllyEarnings | null>;
  allyStats(range: DateRangeQuery, scope?: AllyScope): Promise<AllyStats | null>;
  allyReviews(
    query: { readonly page?: number; readonly perPage?: number; readonly rating?: number },
    scope?: AllyScope,
  ): Promise<AllyReviews | null>;

  /** Descarga CSV (respuesta cruda de la API, para reenviarla al navegador). */
  exportAdminTable(table: AdminTable, query: TableQuery): Promise<Response>;
  exportAllyEarnings(range: DateRangeQuery, scope?: AllyScope): Promise<Response>;
}
