import type { GatewayFeeBearer } from '../shared/types';

/**
 * Reglas de negocio configurables.
 *
 * Todas las cifras salen de la sección "Decisiones de negocio confirmadas" de la
 * especificación. Los valores pendientes de decisión (ver docs/ASSUMPTIONS.md) están
 * marcados y se pueden cambiar sin tocar la lógica.
 */
export interface BusinessRules {
  /** Comisión de ChefConnectMX descontada al aliado, en puntos base (1800 = 18%). */
  readonly commissionBps: number;
  /** Anticipación mínima para reservar. */
  readonly minLeadTimeHours: number;
  /** Plazo normal del aliado para aceptar y del comensal para pagar. */
  readonly responseWindowHours: number;
  /** Si el evento está a menos de estas horas, rige la ventana urgente. */
  readonly urgentThresholdHours: number;
  /** Ventana urgente (aceptar y pagar) para eventos cercanos. */
  readonly urgentWindowHours: number;
  /** Horas tras el servicio para liquidar al aliado (si no hay reclamación abierta). */
  readonly payoutDelayHours: number;
  /** Horas tras terminar el servicio durante las cuales se puede reclamar. */
  readonly claimWindowHours: {
    readonly noncompliance: number;
    readonly health: number;
    readonly damage: number;
  };
  readonly cancellation: {
    /** Cancelación del comensal con más de N días: reembolso total. */
    readonly fullRefundMoreThanDays: number;
    /** Con más de N días (y menos del umbral anterior): reembolso parcial. */
    readonly partialRefundMoreThanDays: number;
    readonly partialRefundBps: number;
    /** Reprogramación sin costo por fuerza mayor. */
    readonly rescheduleWindowMonths: number;
  };
  readonly packages: { readonly min: number; readonly max: number };
  readonly ally: {
    readonly minExperienceYears: number;
    readonly bioWords: { readonly min: number; readonly max: number };
    readonly minGalleryPhotos: number;
    /** Avisos por contratación externa tras los cuales se da de baja. */
    readonly warningsBeforeRemoval: number;
  };
  /**
   * PENDIENTE DE DECISIÓN (spec: "Comisión de Mercado Pago en una reserva sin cancelación").
   * Supuesto vigente: la absorbe ChefConnectMX. Configurable.
   */
  readonly gatewayFeeOnFulfilledBooking: Extract<GatewayFeeBearer, 'platform' | 'ally'>;
  /**
   * Días hábiles que tarda un reembolso de Mercado Pago en verse en la tarjeta o cuenta del comensal (P-03). Informativo:
   * fija expectativas en la Garantía y en la reserva; no interviene en ningún cálculo.
   */
  readonly refundProcessingBusinessDays: { readonly min: number; readonly max: number };
  /** Recordatorios y check-in del día del evento (F5, A-04). La API decide; aquí solo se muestra. */
  readonly operations: {
    /** Con cuántas horas de anticipación se recuerda el evento (de mayor a menor). */
    readonly reminderHours: readonly number[];
    /** El recordatorio de este tramo le pide al aliado confirmar su asistencia. */
    readonly attendanceReminderHours: number;
    /** Desde cuántos minutos antes del inicio se puede marcar «Voy en camino» / «Inicié». */
    readonly checkInOpensMinutesBefore: number;
    /** Hasta cuántos minutos después del fin se puede marcar el check-in («Terminé»). */
    readonly checkInClosesMinutesAfter: number;
  };
}

export const DEFAULT_BUSINESS_RULES: BusinessRules = {
  commissionBps: 1800,
  minLeadTimeHours: 48,
  responseWindowHours: 24,
  urgentThresholdHours: 72,
  urgentWindowHours: 6,
  payoutDelayHours: 48,
  claimWindowHours: { noncompliance: 1, health: 24, damage: 24 },
  cancellation: {
    fullRefundMoreThanDays: 20,
    partialRefundMoreThanDays: 7,
    partialRefundBps: 5000,
    rescheduleWindowMonths: 6,
  },
  packages: { min: 3, max: 4 },
  ally: {
    minExperienceYears: 2,
    bioWords: { min: 80, max: 120 },
    minGalleryPhotos: 3,
    warningsBeforeRemoval: 2,
  },
  gatewayFeeOnFulfilledBooking: 'platform',
  refundProcessingBusinessDays: { min: 5, max: 10 },
  operations: {
    reminderHours: [168, 48, 24, 3],
    attendanceReminderHours: 24,
    checkInOpensMinutesBefore: 240,
    checkInClosesMinutesAfter: 360,
  },
};

type DeepPartial<T> = { readonly [K in keyof T]?: T[K] extends object ? DeepPartial<T[K]> : T[K] };

type PlainObject = Record<string, unknown>;

const isPlainObject = (value: unknown): value is PlainObject =>
  typeof value === 'object' && value !== null && !Array.isArray(value) && !(value instanceof Date);

function deepMerge(base: PlainObject, patch: PlainObject): PlainObject {
  const result: PlainObject = { ...base };
  for (const [key, value] of Object.entries(patch)) {
    if (value === undefined) continue;
    const current = result[key];
    result[key] =
      isPlainObject(current) && isPlainObject(value) ? deepMerge(current, value) : value;
  }
  return result;
}

/** Combina las reglas por defecto con ajustes parciales (p. ej. desde variables de entorno). */
export function createBusinessRules(overrides: DeepPartial<BusinessRules> = {}): BusinessRules {
  return deepMerge(
    { ...DEFAULT_BUSINESS_RULES },
    overrides as PlainObject,
  ) as unknown as BusinessRules;
}
