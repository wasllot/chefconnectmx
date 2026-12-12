import type { Money } from '../shared/money';
import type { GatewayFeeBearer } from '../shared/types';

/** Quién cancela: de esa parte depende el reembolso y quién absorbe la comisión de la pasarela. */
export type CancellationParty = 'diner' | 'ally';
export type CancellationReason = 'standard' | 'force_majeure';

export type RefundTier = 'full' | 'partial' | 'none' | 'ally_fault';

export interface RefundOutcome {
  readonly kind: 'refund';
  readonly party: CancellationParty;
  readonly tier: RefundTier;
  /** Lo que se devuelve al comensal (ya sin la comisión de la pasarela si cancela él). */
  readonly refund: Money;
  /** Parte del total pagado que no se devuelve (antes de comisión). */
  readonly retained: Money;
  /** Comisión de ChefConnectMX sobre lo retenido. */
  readonly commission: Money;
  /** Lo que recibe el aliado: lo retenido menos la comisión. */
  readonly allyPayout: Money;
  /** Cargo al aliado a descontar de pagos futuros (comisión de la pasarela si él cancela). */
  readonly allyCharge: Money;
  readonly gatewayFeeBearer: GatewayFeeBearer;
  /** Si cancela el aliado, el comensal puede elegir un aliado alternativo en lugar del reembolso. */
  readonly offerAlternativeAlly: boolean;
}

/** Fuerza mayor: sin reembolso, reprogramación sin costo dentro del plazo. */
export interface RescheduleOutcome {
  readonly kind: 'reschedule';
  readonly rescheduleUntil: Date;
}

/** Se canceló antes de pagar: no hay dinero que mover. */
export interface NoChargeOutcome {
  readonly kind: 'no_charge';
}

export type CancellationOutcome = RefundOutcome | RescheduleOutcome | NoChargeOutcome;
