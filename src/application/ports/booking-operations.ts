import type { AllyAvailability, CheckInStep, CheckInTimes } from '@/domain/booking/operations';
import type { Result } from '@/domain/shared/result';
import type { BookingId, LocalizedText } from '@/domain/shared/types';
import type { Actor } from '../actor';
import type { AllyBookingItem, AllyScope, RejectionReason } from '../read-models/panels';

export type { AllyAvailability } from '@/domain/booking/operations';

/**
 * Operación de reservas (F5, docs/API-F5-OPERACION.md): disponibilidad pública para el formulario de reserva, check-in
 * del aliado, bandeja de solicitudes con el detalle completo y plantillas de mensaje. La API decide permisos y reglas;
 * aquí solo se declara qué entra y qué sale.
 */

export interface CheckInInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  readonly step: CheckInStep;
}

export interface CheckInResult {
  readonly step: CheckInStep;
  /** Hora del paso (la original si ya estaba marcado: la API es idempotente). */
  readonly at: Date;
  readonly checkIn: CheckInTimes;
}

/** Bandeja del aliado agrupada por la API (`GET /panel/ally/requests`). */
export interface AllyRequests {
  readonly pending: readonly AllyBookingItem[];
  readonly awaitingPayment: readonly AllyBookingItem[];
  readonly upcoming: readonly AllyBookingItem[];
  readonly history: readonly AllyBookingItem[];
}

/** Plantilla de mensaje del aliado para rechazar (un texto por idioma). */
export interface MessageTemplate {
  readonly id: string;
  readonly purpose: 'rejection';
  readonly name: string;
  readonly reasonCode: RejectionReason | null;
  readonly body: LocalizedText;
  readonly createdAt: Date;
  readonly updatedAt: Date;
}

export interface SaveTemplateInput {
  /** `null` para crear una nueva. */
  readonly id: string | null;
  readonly name: string;
  readonly reasonCode: RejectionReason | null;
  readonly body: LocalizedText;
}

/** Límites de una plantilla (los mismos que valida la API). */
export const TEMPLATE_LIMITS = { name: 80, body: 500, perAlly: 20 } as const;

export interface BookingOperations {
  /** Disponibilidad pública del aliado; `null` si no existe o no es reservable. */
  availability(
    allyId: string,
    range?: { readonly from?: string; readonly to?: string },
  ): Promise<AllyAvailability | null>;
  checkIn(input: CheckInInput): Promise<Result<CheckInResult>>;
  /** `null` si la cuenta no tiene perfil de aliado. */
  allyRequests(scope?: AllyScope): Promise<AllyRequests | null>;
  listTemplates(): Promise<readonly MessageTemplate[]>;
  saveTemplate(input: SaveTemplateInput): Promise<Result<{ readonly id: string }>>;
  deleteTemplate(id: string): Promise<Result<void>>;
}
