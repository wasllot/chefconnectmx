import type { Money } from '../shared/money';
import type {
  AllyId,
  BookingId,
  CourseId,
  DishId,
  PackageId,
  UserId,
  ZoneId,
} from '../shared/types';
import type { CancellationParty, RefundOutcome } from './cancellation';
import type { Allergen, AllergySeverity } from './operations';

export const BOOKING_STATUSES = [
  'requested', // solicitada, sin pago
  'accepted', // aceptada por el aliado; fecha apartada, en espera de pago
  'confirmed', // pagada y confirmada
  'completed', // servicio concluido
  'settled', // liquidada al aliado
  'rejected',
  'expired',
  'cancelled',
  'refunded',
] as const;
export type BookingStatus = (typeof BOOKING_STATUSES)[number];

export interface InvoiceData {
  readonly rfc: string;
  readonly legalName: string;
  readonly postalCode: string;
  readonly taxRegime: string;
  readonly cfdiUse: string;
}

export interface BookingSelection {
  readonly courseId: CourseId;
  readonly dishId: DishId;
}

export interface BookingProps {
  readonly id: BookingId;
  readonly folio: string;
  readonly dinerId: UserId;
  readonly allyId: AllyId;
  readonly packageId: PackageId;
  readonly zoneId: ZoneId;
  readonly startsAt: Date;
  readonly endsAt: Date;
  readonly address: string;
  readonly guests: number;
  readonly selections: readonly BookingSelection[];
  readonly dietaryRestrictions: string | null;
  readonly hasHealthRestrictions: boolean;
  /** Consentimiento expreso para compartir datos de salud con el aliado. */
  readonly sensitiveDataConsentAt: Date | null;
  readonly notes: string | null;
  readonly invoice: InvoiceData | null;
  /** Versión de los T&C aceptada al enviar la solicitud y cuándo (RF-21). */
  readonly termsVersion: string;
  readonly termsAcceptedAt: Date;
  // Montos: instantánea calculada por la API al crear la solicitud.
  readonly pricePerPerson: Money;
  readonly total: Money;
  readonly commission: Money;
  readonly allyPayout: Money;
  readonly status: BookingStatus;
  readonly acceptanceDeadline: Date;
  readonly paymentDeadline: Date | null;
  /** Se avisa al comensal antes de cobrar: no es reembolsable (evento a 7 días o menos). */
  readonly nonRefundable: boolean;
  readonly checkoutUrl: string | null;
  readonly rejectionReason: string | null;
  readonly cancelledAt: Date | null;
  readonly cancelledBy: CancellationParty | null;
  readonly cancellation: RefundOutcome | null;
  /** Fuerza mayor: hasta cuándo se puede reprogramar sin costo. */
  readonly rescheduleUntil: Date | null;
  readonly reminderSentAt: Date | null;
  readonly acceptedAt: Date | null;
  readonly paidAt: Date | null;
  readonly completedAt: Date | null;
  readonly settledAt: Date | null;
  readonly createdAt: Date;
  readonly updatedAt: Date;
  /** Versión para control de concurrencia optimista (la gestiona la API). */
  readonly version: number;
  // ---- Operación (F5, docs/API-F5-OPERACION.md) ----
  /** Alérgenos declarados (códigos, orden canónico); `[]` si no hay. */
  readonly allergens: readonly Allergen[];
  readonly allergySeverity: AllergySeverity;
  /** Cuándo el aliado confirmó expresamente, al aceptar, que puede atender las alergias. */
  readonly allergiesConfirmedAt: Date | null;
  /** Check-in del aliado: asistencia confirmada, «Voy en camino», «Inicié» y «Terminé». */
  readonly attendanceConfirmedAt: Date | null;
  readonly onTheWayAt: Date | null;
  readonly startedAt: Date | null;
  readonly finishedAt: Date | null;
}

/**
 * Reserva tal como la entrega la API de Laravel (`GET /bookings/{folio}`), que es la dueña del ciclo de vida: las
 * transiciones (aceptar, pagar, cancelar, reprogramar…) y sus reglas viven allá. Aquí solo se lee.
 */
export class Booking {
  private constructor(readonly props: BookingProps) {}

  static rehydrate(props: BookingProps): Booking {
    return new Booking(props);
  }

  get id(): BookingId {
    return this.props.id;
  }

  get status(): BookingStatus {
    return this.props.status;
  }
}
