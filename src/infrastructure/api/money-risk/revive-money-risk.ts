import type {
  BlocklistEntry,
  ClaimDetail,
  ClaimEvidence,
  DisputeList,
  DisputeRow,
  EmailDetail,
  EmailList,
  EmailRow,
  PayoutRisk,
} from '@/application/ports/money-risk';
import { ApiError } from '../api-client';
import { toDate, toDateOrNull, toMoney, type Json } from '../revive';

/**
 * Reconstrucción de las respuestas de dinero y riesgo (docs/API-F5-DINERO.md): fechas ISO → `Date` y centavos → `Money`. Un
 * monto que no es entero o una fecha inválida rompen el contrato (`ApiError('invalid_response')`).
 */

const toMoneyOrNull = (value: unknown, what: string) =>
  value === null || value === undefined ? null : toMoney(value, what);

const list = <T>(value: unknown, what: string, revive: (item: never) => T): T[] => {
  if (!Array.isArray(value)) {
    throw new ApiError(
      'invalid_response',
      `Respuesta de dinero y riesgo fuera de contrato: ${what}`,
    );
  }
  return value.map((item) => revive(item as never));
};

const reviveEvidence = (dto: Json<ClaimEvidence>): ClaimEvidence => ({
  ...dto,
  createdAt: toDate(dto.createdAt, 'claim.evidence.createdAt'),
});

export const reviveClaimDetail = (dto: Json<ClaimDetail>): ClaimDetail => ({
  ...dto,
  createdAt: toDate(dto.createdAt, 'claim.createdAt'),
  allyResponseDeadline: toDateOrNull(dto.allyResponseDeadline, 'claim.allyResponseDeadline'),
  allyRespondedAt: toDateOrNull(dto.allyRespondedAt, 'claim.allyRespondedAt'),
  evidence: list(dto.evidence, 'claim.evidence', reviveEvidence),
  refundAmount: toMoneyOrNull(dto.refundAmount, 'claim.refundAmount'),
  creditAmount: toMoneyOrNull(dto.creditAmount, 'claim.creditAmount'),
  allyCharge: toMoney(dto.allyCharge, 'claim.allyCharge'),
  resolvedAt: toDateOrNull(dto.resolvedAt, 'claim.resolvedAt'),
  paidTotal: toMoney(dto.paidTotal, 'claim.paidTotal'),
  allyPayout: toMoney(dto.allyPayout, 'claim.allyPayout'),
  refundable: toMoney(dto.refundable, 'claim.refundable'),
});

export const reviveDisputeRow = (dto: Json<DisputeRow>): DisputeRow => ({
  ...dto,
  amount: toMoney(dto.amount, 'dispute.amount'),
  openedAt: toDate(dto.openedAt, 'dispute.openedAt'),
  deadlineAt: toDate(dto.deadlineAt, 'dispute.deadlineAt'),
  submittedAt: toDateOrNull(dto.submittedAt, 'dispute.submittedAt'),
  resolvedAt: toDateOrNull(dto.resolvedAt, 'dispute.resolvedAt'),
});

export const reviveDisputeList = (dto: Json<DisputeList>): DisputeList => ({
  items: list(dto.items, 'disputes.items', reviveDisputeRow),
  total: dto.total,
  page: dto.page,
  perPage: dto.perPage,
  summary: {
    active: dto.summary.active,
    overdue: dto.summary.overdue,
    dueSoon: dto.summary.dueSoon,
    activeAmount: toMoney(dto.summary.activeAmount, 'disputes.summary.activeAmount'),
  },
});

export const revivePayoutRisk = (dto: Json<PayoutRisk>): PayoutRisk => ({
  ...dto,
  heldUntil: toDateOrNull(dto.heldUntil, 'payoutRisk.heldUntil'),
  lastChangeAt: toDateOrNull(dto.lastChangeAt, 'payoutRisk.lastChangeAt'),
});

export const reviveBlocklistEntry = (dto: Json<BlocklistEntry>): BlocklistEntry => ({
  ...dto,
  createdAt: toDate(dto.createdAt, 'blocklist.createdAt'),
});

export const reviveEmailRow = (dto: Json<EmailRow>): EmailRow => ({
  ...dto,
  nextAttemptAt: toDateOrNull(dto.nextAttemptAt, 'email.nextAttemptAt'),
  sentAt: toDateOrNull(dto.sentAt, 'email.sentAt'),
  createdAt: toDate(dto.createdAt, 'email.createdAt'),
});

export const reviveEmailDetail = (dto: Json<EmailDetail>): EmailDetail => ({
  ...reviveEmailRow(dto),
  text: dto.text,
  html: dto.html,
});

export const reviveEmailList = (dto: Json<EmailList>): EmailList => ({
  items: list(dto.items, 'emails.items', reviveEmailRow),
  total: dto.total,
  page: dto.page,
  perPage: dto.perPage,
  kinds: [...dto.kinds],
  counts: { pending: dto.counts.pending, sent: dto.counts.sent, failed: dto.counts.failed },
});
