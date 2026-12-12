import type { Money } from '@/domain/shared/money';
import type { BookingView } from '../read-models/booking-view';

/** Correo "enviado" en desarrollo (no sale nada por internet). */
export interface DevOutboxMessage {
  readonly to: string;
  readonly subject: string;
  readonly text: string;
  readonly html: string;
  readonly createdAt: Date;
}

/** Cobro de la pasarela simulada: lo que muestra la pantalla `/dev/checkout/<folio>`. */
export interface DevCheckout {
  readonly view: BookingView;
  readonly title: string;
  readonly total: Money;
}

/**
 * Herramientas que solo existen en desarrollo local: pasarela de pagos simulada y bandeja de correos.
 * Se implementan sobre las rutas `/dev/*` de la API de Laravel (que solo existen fuera de producción).
 */
export interface DevTools {
  /** El cobro simulado de una reserva, o `null` si no existe. */
  getCheckout(folio: string): Promise<DevCheckout | null>;
  /** Simula que el comensal pagó (o falló) y entrega la notificación al mismo flujo que usa Mercado Pago real. */
  simulatePayment(folio: string, outcome: 'approved' | 'rejected'): Promise<void>;
  /** Correos "enviados" (el más reciente primero), o `null` si no hay bandeja. */
  listOutbox(): Promise<readonly DevOutboxMessage[] | null>;
}
