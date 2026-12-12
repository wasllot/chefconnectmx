import type { ClaimType } from '@/domain/booking/claims';
import type { Money } from '@/domain/shared/money';
import type { Result } from '@/domain/shared/result';
import type { AllyId, BookingId } from '@/domain/shared/types';
import type { UploadedFile } from '../uploads';

/**
 * Dinero y riesgo (F5, docs/API-F5-DINERO.md): reclamaciones con evidencia (M-03), contracargos (M-04), antifraude de la CLABE
 * (M-06) y la bandeja de salida de correos (M-07). Lo implementa el adaptador HTTP (`src/infrastructure/api/money-risk`); las
 * reglas (plazos, topes, retenciones) las decide la API y la web solo las muestra.
 */

// ---- M-03 · Reclamaciones -----------------------------------------------------------------------

export const CLAIM_OUTCOMES = ['partial_refund', 'full_refund', 'credit', 'no_change'] as const;
export type ClaimOutcome = (typeof CLAIM_OUTCOMES)[number];
export type ClaimParty = 'diner' | 'ally';

export interface ClaimEvidence {
  readonly id: string;
  readonly party: ClaimParty;
  readonly fileName: string;
  readonly contentType: string;
  readonly sizeBytes: number;
  readonly createdAt: Date;
}

/** Reclamación completa: la ven el comensal que la abrió, el aliado de la reserva y el administrador. */
export interface ClaimDetail {
  readonly id: string;
  readonly bookingId: BookingId;
  readonly folio: string;
  readonly type: ClaimType;
  readonly status: 'open' | 'resolved';
  readonly description: string;
  readonly openedByName: string;
  readonly allyId: AllyId;
  readonly allyName: string;
  readonly createdAt: Date;
  /** Plazo del aliado para responder (`null` en reclamaciones anteriores a M-03). */
  readonly allyResponseDeadline: Date | null;
  readonly allyResponse: string | null;
  readonly allyRespondedAt: Date | null;
  readonly evidence: readonly ClaimEvidence[];
  readonly resolution: string | null;
  readonly outcome: ClaimOutcome | null;
  readonly refundAmount: Money | null;
  readonly creditAmount: Money | null;
  readonly allyCharge: Money;
  readonly refundId: string | null;
  readonly resolvedAt: Date | null;
  readonly resolvedByName: string | null;
  readonly paidTotal: Money;
  readonly allyPayout: Money;
  /** Lo que aún se puede devolver del pago aprobado (tope del reembolso). */
  readonly refundable: Money;
}

export interface OpenClaimWithEvidenceInput {
  readonly bookingId: BookingId;
  readonly type: ClaimType;
  readonly description: string;
  /** Fotos o PDF; la API valida cantidad, tamaño y firma real. */
  readonly files: readonly UploadedFile[];
}

export interface RespondToClaimInput {
  readonly claimId: string;
  readonly response: string;
  readonly files: readonly UploadedFile[];
}

export interface ResolveClaimWithOutcomeInput {
  readonly claimId: string;
  readonly resolution: string;
  readonly outcome: ClaimOutcome;
  /** Reembolso parcial o crédito. */
  readonly amount: Money | null;
  /** Descuento al aliado (solo con un reembolso). */
  readonly allyCharge: Money | null;
}

// ---- M-04 · Contracargos ------------------------------------------------------------------------

export const DISPUTE_STATUSES = ['open', 'submitted', 'won', 'lost'] as const;
export type DisputeStatus = (typeof DISPUTE_STATUSES)[number];

export interface DisputeRow {
  readonly id: string;
  /** `null` = contracargo sobre un pago que no es nuestro (anomalía registrada). */
  readonly bookingId: BookingId | null;
  readonly folio: string | null;
  readonly allyId: AllyId | null;
  readonly allyName: string | null;
  readonly dinerName: string | null;
  readonly provider: string;
  readonly providerDisputeId: string;
  readonly providerPaymentId: string | null;
  readonly status: DisputeStatus;
  readonly providerStatus: string | null;
  readonly amount: Money;
  readonly reason: string | null;
  readonly openedAt: Date;
  readonly deadlineAt: Date;
  readonly submittedAt: Date | null;
  readonly resolvedAt: Date | null;
  readonly resolution: string | null;
  readonly resolvedByName: string | null;
  /** ¿Ya se le pagó al aliado esa reserva? (la retención ya no la alcanza). */
  readonly allyPaid: boolean;
}

export interface DisputeList {
  readonly items: readonly DisputeRow[];
  readonly total: number;
  readonly page: number;
  readonly perPage: number;
  readonly summary: {
    readonly active: number;
    readonly overdue: number;
    readonly dueSoon: number;
    readonly activeAmount: Money;
  };
}

export interface DisputeQuery {
  readonly status?: readonly DisputeStatus[];
  readonly due?: 'overdue' | 'soon';
  readonly q?: string;
  readonly page?: number;
  readonly perPage?: number;
}

// ---- M-06 · Antifraude de la CLABE --------------------------------------------------------------

export type PayoutRiskStatus = 'clear' | 'held' | 'blocked';
export type PayoutRiskReason = 'clabe_change' | 'velocity' | 'blocklist';

export interface PayoutRisk {
  readonly allyId: AllyId;
  readonly allyName: string;
  readonly status: PayoutRiskStatus;
  readonly reason: PayoutRiskReason | null;
  /** Hasta cuándo se retiene (solo `held`). */
  readonly heldUntil: Date | null;
  /** Retención que el administrador puede liberar (no hay con la lista de bloqueo). */
  readonly holdId: string | null;
  readonly clabeLast4: string | null;
  readonly changesInWindow: number;
  readonly lastChangeAt: Date | null;
}

export interface BlocklistEntry {
  readonly id: string;
  readonly bankCode: string;
  readonly last4: string;
  readonly reason: string;
  readonly createdAt: Date;
  readonly createdByName: string | null;
}

// ---- M-07 · Bandeja de salida -------------------------------------------------------------------

export const EMAIL_STATUSES = ['pending', 'sent', 'failed'] as const;
export type EmailStatus = (typeof EMAIL_STATUSES)[number];

export interface EmailRow {
  readonly id: number;
  /** Aviso que lo originó (`booking.paymentConfirmed`, `account.claimOpened`…). */
  readonly kind: string;
  readonly to: string;
  readonly subject: string;
  readonly status: EmailStatus;
  readonly attempts: number;
  readonly lastError: string | null;
  readonly nextAttemptAt: Date | null;
  readonly sentAt: Date | null;
  readonly createdAt: Date;
}

export interface EmailDetail extends EmailRow {
  readonly text: string;
  readonly html: string;
}

export interface EmailList {
  readonly items: readonly EmailRow[];
  readonly total: number;
  readonly page: number;
  readonly perPage: number;
  readonly kinds: readonly string[];
  readonly counts: Readonly<Record<EmailStatus, number>>;
}

export interface EmailQuery {
  readonly status?: readonly EmailStatus[];
  readonly kind?: string;
  readonly q?: string;
  readonly page?: number;
  readonly perPage?: number;
}

/** Operaciones de dinero y riesgo que usa la web. Las lecturas lanzan ante fallos técnicos; las escrituras devuelven `Result`. */
export interface MoneyRisk {
  // M-03
  listClaims(query?: {
    readonly status?: 'open' | 'resolved';
    readonly bookingId?: BookingId;
  }): Promise<readonly ClaimDetail[]>;
  getClaim(id: string): Promise<ClaimDetail | null>;
  openClaim(input: OpenClaimWithEvidenceInput): Promise<Result<{ readonly claimId: string }>>;
  respondToClaim(input: RespondToClaimInput): Promise<Result<void>>;
  resolveClaim(input: ResolveClaimWithOutcomeInput): Promise<Result<void>>;
  /** Archivo de evidencia tal cual (para reenviarlo con `forwardDownload`). */
  claimEvidence(evidenceId: string): Promise<Response>;

  // M-04
  listDisputes(query?: DisputeQuery): Promise<DisputeList>;
  getDispute(id: string): Promise<DisputeRow | null>;
  changeDisputeStatus(input: {
    readonly disputeId: string;
    readonly status: 'submitted' | 'won' | 'lost';
    readonly note: string;
  }): Promise<Result<void>>;
  /** Paquete de evidencia (HTML imprimible) tal cual. */
  disputeEvidence(id: string): Promise<Response>;

  // M-06
  /** Estado de pagos del aliado de la sesión (o de `allyId`, solo administrador); `null` si no hay aliado. */
  payoutStatus(allyId?: AllyId): Promise<PayoutRisk | null>;
  payoutHolds(): Promise<readonly PayoutRisk[]>;
  releaseHold(holdId: string, note: string): Promise<Result<void>>;
  blocklist(): Promise<readonly BlocklistEntry[]>;
  blockClabe(clabe: string, reason: string): Promise<Result<{ readonly id: string }>>;
  unblockClabe(id: string): Promise<Result<void>>;

  // M-07
  listEmails(query?: EmailQuery): Promise<EmailList>;
  getEmail(id: number): Promise<EmailDetail | null>;
  resendEmail(id: number): Promise<Result<void>>;

  // Solo desarrollo (la API responde 404 fuera de desarrollo).
  simulateChargeback(folio: string): Promise<Result<{ readonly outcome: string }>>;
  mailOutage(): Promise<boolean | null>;
  setMailOutage(down: boolean): Promise<Result<void>>;
}
