import { parseTimeOfDay, formatTimeOfDay } from '../catalog/availability';
import type { BusinessRules } from '../rules/business-rules';
import { fromLocalDateTime, toLocalDateTime } from '../shared/time';
import type { BookingStatus } from './booking';

/**
 * Operación de reservas (F5, docs/API-F5-OPERACION.md): alergias estructuradas, check-in del aliado y disponibilidad
 * para el formulario de reserva. Funciones puras que la interfaz usa para **mostrar**; la API vuelve a validar todo.
 */

// ---- Alergias (P-05) -----------------------------------------------------------------------------

/** Los 14 alérgenos de declaración obligatoria más «otro», en orden canónico (mismos códigos que la API). */
export const ALLERGENS = [
  'gluten',
  'crustaceans',
  'egg',
  'fish',
  'peanut',
  'soy',
  'dairy',
  'tree_nuts',
  'celery',
  'mustard',
  'sesame',
  'sulphites',
  'molluscs',
  'lupin',
  'other',
] as const;
export type Allergen = (typeof ALLERGENS)[number];

export const ALLERGY_SEVERITIES = ['none', 'mild', 'severe'] as const;
export type AllergySeverity = (typeof ALLERGY_SEVERITIES)[number];

export const isAllergen = (value: unknown): value is Allergen =>
  typeof value === 'string' && (ALLERGENS as readonly string[]).includes(value);

export const isAllergySeverity = (value: unknown): value is AllergySeverity =>
  typeof value === 'string' && (ALLERGY_SEVERITIES as readonly string[]).includes(value);

/** Códigos válidos, sin repetir y en el orden canónico (lo desconocido se descarta). */
export function normalizeAllergens(values: readonly unknown[]): Allergen[] {
  return ALLERGENS.filter((allergen) => values.includes(allergen));
}

/** ¿La reserva declara alérgenos? (entonces el aliado debe confirmar expresamente al aceptar). */
export const hasAllergies = (props: { readonly allergens: readonly Allergen[] }): boolean =>
  props.allergens.length > 0;

/**
 * Las mismas reglas de consistencia que la API (`allergy_details_invalid`): con alérgenos la gravedad es leve o grave, sin
 * ellos es `none`, y «otro» exige describirlo en el texto libre.
 */
export function allergyDetailsValid(
  allergens: readonly Allergen[],
  severity: AllergySeverity,
  freeText: string | null,
): boolean {
  if (allergens.length === 0) return severity === 'none';
  if (severity === 'none') return false;
  return !allergens.includes('other') || (freeText ?? '').trim() !== '';
}

// ---- Check-in del aliado (A-04) ------------------------------------------------------------------

export const CHECK_IN_STEPS = ['attendance', 'on_the_way', 'started', 'finished'] as const;
export type CheckInStep = (typeof CHECK_IN_STEPS)[number];

/** Pasos del día del evento, en orden (la confirmación de asistencia va aparte y es opcional). */
export const EVENT_STEPS = [
  'on_the_way',
  'started',
  'finished',
] as const satisfies readonly CheckInStep[];
export type EventStep = (typeof EVENT_STEPS)[number];

export const isCheckInStep = (value: unknown): value is CheckInStep =>
  typeof value === 'string' && (CHECK_IN_STEPS as readonly string[]).includes(value);

export interface CheckInTimes {
  readonly attendanceConfirmedAt: Date | null;
  readonly onTheWayAt: Date | null;
  readonly startedAt: Date | null;
  readonly finishedAt: Date | null;
}

/**
 * Estado de un paso: `done` (marcado), `open` (se puede marcar ahora), `locked` (falta el paso anterior), `not_yet` (la
 * ventana aún no abre) o `closed` (la ventana ya cerró o la reserva no está en un estado que lo permita).
 */
export type CheckInStepStatus = 'done' | 'open' | 'locked' | 'not_yet' | 'closed';

export interface CheckInStepState {
  readonly step: CheckInStep;
  readonly status: CheckInStepStatus;
  /** Hora en que se marcó (si `done`). */
  readonly at: Date | null;
  /** Desde cuándo se podrá marcar (si `not_yet`). */
  readonly opensAt: Date | null;
}

export interface CheckInPlan {
  readonly attendance: CheckInStepState;
  readonly steps: readonly CheckInStepState[];
  /** El siguiente paso del día del evento que falta (aunque todavía no abra), o `null` si ya no hay. */
  readonly next: EventStep | null;
}

const MS_PER_MINUTE = 60_000;

const timeOf = (times: CheckInTimes, step: CheckInStep): Date | null =>
  step === 'attendance'
    ? times.attendanceConfirmedAt
    : step === 'on_the_way'
      ? times.onTheWayAt
      : step === 'started'
        ? times.startedAt
        : times.finishedAt;

/**
 * Qué pasos del check-in se pueden marcar ahora (espejo de `Booking::checkIn` de la API):
 *
 * - «Confirmar asistencia»: solo con la reserva `confirmed`, antes de `endsAt` y antes de «Voy en camino».
 * - «Voy en camino» → «Inicié» → «Terminé», en orden, con la reserva `confirmed` (o `completed`, que el planificador pone al
 *   llegar `endsAt`), entre `startsAt − checkInOpensMinutesBefore` y `endsAt + checkInClosesMinutesAfter`.
 */
export function checkInPlan(input: {
  readonly status: BookingStatus;
  readonly startsAt: Date;
  readonly endsAt: Date;
  readonly checkIn: CheckInTimes;
  readonly now: Date;
  readonly rules: BusinessRules['operations'];
}): CheckInPlan {
  const { status, startsAt, endsAt, checkIn, now, rules } = input;
  const opensAt = new Date(startsAt.getTime() - rules.checkInOpensMinutesBefore * MS_PER_MINUTE);
  const closesAt = new Date(endsAt.getTime() + rules.checkInClosesMinutesAfter * MS_PER_MINUTE);
  const eventStatusOk = status === 'confirmed' || status === 'completed';

  const attendanceAt = checkIn.attendanceConfirmedAt;
  const attendance: CheckInStepState = attendanceAt
    ? { step: 'attendance', status: 'done', at: attendanceAt, opensAt: null }
    : {
        step: 'attendance',
        status:
          status === 'confirmed' && checkIn.onTheWayAt === null && now < endsAt ? 'open' : 'closed',
        at: null,
        opensAt: null,
      };

  let previousDone = true;
  const steps = EVENT_STEPS.map((step): CheckInStepState => {
    const at = timeOf(checkIn, step);
    let state: CheckInStepState;
    if (at) state = { step, status: 'done', at, opensAt: null };
    else if (!eventStatusOk || now > closesAt)
      state = { step, status: 'closed', at: null, opensAt: null };
    else if (!previousDone) state = { step, status: 'locked', at: null, opensAt: null };
    else if (now < opensAt) state = { step, status: 'not_yet', at: null, opensAt };
    else state = { step, status: 'open', at: null, opensAt: null };
    previousDone = at !== null;
    return state;
  });

  const pending = steps.find((s) => s.status !== 'done' && s.status !== 'closed');
  return { attendance, steps, next: pending ? (pending.step as EventStep) : null };
}

// ---- Disponibilidad para el formulario de reserva --------------------------------------------------

/** Respuesta de `GET /allies/{allyId}/availability` (fechas ya como `Date`). */
export interface AllyAvailability {
  readonly allyId: string;
  readonly timezone: string;
  readonly from: string;
  readonly to: string;
  readonly earliestStartsAt: Date;
  readonly maxEventsPerWeek: number;
  readonly windows: ReadonlyArray<{
    readonly isoWeekday: number;
    readonly start: string;
    readonly end: string;
  }>;
  readonly blockedDates: readonly string[];
  readonly busy: ReadonlyArray<{ readonly startsAt: Date; readonly endsAt: Date }>;
  readonly fullWeeks: readonly string[];
}

/**
 * Estado de un día en el calendario del formulario: `available` (hay al menos un horario), `off` (el aliado no trabaja ese
 * día de la semana), `blocked` (fecha bloqueada), `full` (semana con el máximo de eventos), `busy` (sus horarios ya están
 * ocupados) o `unavailable` (antes de la anticipación mínima o fuera del rango consultado).
 */
export type DayStatus = 'available' | 'off' | 'blocked' | 'full' | 'busy' | 'unavailable';

const DATE = /^(\d{4})-(\d{2})-(\d{2})$/;

/** Suma días a una fecha local `YYYY-MM-DD`. */
export function addDaysToDate(date: string, days: number): string {
  const [y, m, d] = date.split('-').map(Number) as [number, number, number];
  return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10);
}

/** Día de la semana ISO (1 = lunes … 7 = domingo) de una fecha local `YYYY-MM-DD`. */
export function isoWeekdayOf(date: string): number {
  const [y, m, d] = date.split('-').map(Number) as [number, number, number];
  const js = new Date(Date.UTC(y, m - 1, d)).getUTCDay();
  return js === 0 ? 7 : js;
}

/** Lunes (fecha local) de la semana de `date`. */
export const mondayOf = (date: string): string => addDaysToDate(date, 1 - isoWeekdayOf(date));

const windowsOf = (availability: AllyAvailability, date: string) =>
  availability.windows
    .filter((w) => w.isoWeekday === isoWeekdayOf(date))
    .map((w) => ({ start: parseTimeOfDay(w.start), end: parseTimeOfDay(w.end) }))
    .filter((w): w is { start: number; end: number } => w.start !== null && w.end !== null);

/**
 * Horas de inicio posibles (`HH:mm`, cada `stepMinutes`) para una fecha local: dentro de una ventana del aliado con el
 * servicio completo, después de `earliestStartsAt` y sin empalmarse con un evento ocupado. Vacío si el día no está
 * disponible.
 */
export function startTimesFor(
  availability: AllyAvailability,
  date: string,
  durationMinutes: number,
  stepMinutes = 30,
): string[] {
  if (!DATE.test(date) || date < availability.from || date > availability.to) return [];
  if (availability.blockedDates.includes(date)) return [];
  if (availability.fullWeeks.includes(mondayOf(date))) return [];
  const times: string[] = [];
  for (const window of windowsOf(availability, date)) {
    for (let minute = window.start; minute + durationMinutes <= window.end; minute += stepMinutes) {
      const time = formatTimeOfDay(minute);
      const startsAt = fromLocalDateTime(date, time);
      if (!startsAt || startsAt < availability.earliestStartsAt) continue;
      const endsAt = new Date(startsAt.getTime() + durationMinutes * MS_PER_MINUTE);
      const clash = availability.busy.some((e) => e.startsAt < endsAt && startsAt < e.endsAt);
      if (!clash && !times.includes(time)) times.push(time);
    }
  }
  return times.sort();
}

/** Estado de un día para el calendario (ver `DayStatus`). */
export function dayStatus(
  availability: AllyAvailability,
  date: string,
  durationMinutes: number,
): DayStatus {
  if (!DATE.test(date) || date < availability.from || date > availability.to) return 'unavailable';
  const earliest = toLocalDateTime(availability.earliestStartsAt).date;
  if (date < earliest) return 'unavailable';
  if (availability.blockedDates.includes(date)) return 'blocked';
  if (windowsOf(availability, date).length === 0) return 'off';
  if (availability.fullWeeks.includes(mondayOf(date))) return 'full';
  return startTimesFor(availability, date, durationMinutes).length > 0 ? 'available' : 'busy';
}

/** Primera fecha disponible del rango (o `null`). */
export function firstAvailableDate(
  availability: AllyAvailability,
  durationMinutes: number,
): string | null {
  for (let date = availability.from; date <= availability.to; date = addDaysToDate(date, 1)) {
    if (dayStatus(availability, date, durationMinutes) === 'available') return date;
  }
  return null;
}
