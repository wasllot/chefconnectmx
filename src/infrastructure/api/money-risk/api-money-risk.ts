import type {
  BlocklistEntry,
  ClaimDetail,
  DisputeList,
  DisputeQuery,
  DisputeRow,
  EmailDetail,
  EmailList,
  EmailQuery,
  MoneyRisk,
  OpenClaimWithEvidenceInput,
  PayoutRisk,
  ResolveClaimWithOutcomeInput,
  RespondToClaimInput,
} from '@/application/ports/money-risk';
import type { UploadedFile } from '@/application/uploads';
import type { Result } from '@/domain/shared/result';
import type { AllyId } from '@/domain/shared/types';
import { mapResult, type ApiClient } from '../api-client';
import type { Json } from '../revive';
import {
  reviveBlocklistEntry,
  reviveClaimDetail,
  reviveDisputeList,
  reviveDisputeRow,
  reviveEmailDetail,
  reviveEmailList,
  revivePayoutRisk,
} from './revive-money-risk';

const enc = encodeURIComponent;
const done = (): undefined => undefined;

/** Partes `evidence[0]`, `evidence[1]`… (PHP las lee como el arreglo `evidence`). */
const evidenceParts = (files: readonly UploadedFile[]): Record<string, UploadedFile> =>
  Object.fromEntries(files.map((file, index) => [`evidence[${index}]`, file]));

/**
 * Dinero y riesgo sobre HTTP (docs/API-F5-DINERO.md). Las lecturas que pueden no existir devuelven `null` ante un 404; las
 * escrituras devuelven el `Result` de la API (`claim_resolution_invalid`, `payout_on_hold`…). Las descargas (evidencia,
 * paquete de un contracargo) se piden crudas para que el servidor web las reenvíe sin exponer la API.
 */
export class ApiMoneyRisk implements MoneyRisk {
  constructor(private readonly client: ApiClient) {}

  // ---- M-03 · Reclamaciones -----------------------------------------------------------------

  async listClaims(
    query: { readonly status?: 'open' | 'resolved'; readonly bookingId?: string } = {},
  ): Promise<readonly ClaimDetail[]> {
    const data = await this.client.read<Json<ClaimDetail>[]>('/claims', {
      query: { status: query.status, bookingId: query.bookingId },
    });
    return data.map(reviveClaimDetail);
  }

  async getClaim(id: string): Promise<ClaimDetail | null> {
    const data = await this.client.readOrNull<Json<ClaimDetail>>(`/claims/${enc(id)}`);
    return data ? reviveClaimDetail(data) : null;
  }

  openClaim({
    bookingId,
    type,
    description,
    files,
  }: OpenClaimWithEvidenceInput): Promise<Result<{ readonly claimId: string }>> {
    // `{folio}` acepta el UUID de la reserva (acuerdo 1 de docs/API.md).
    return this.client.request<{ claimId: string }>('POST', `/bookings/${enc(bookingId)}/claims`, {
      multipart: { fields: { type, description }, files: evidenceParts(files) },
    });
  }

  async respondToClaim({ claimId, response, files }: RespondToClaimInput): Promise<Result<void>> {
    return mapResult(
      await this.client.request<null>('POST', `/claims/${enc(claimId)}/response`, {
        multipart: { fields: { response }, files: evidenceParts(files) },
      }),
      done,
    );
  }

  async resolveClaim({
    claimId,
    resolution,
    outcome,
    amount,
    allyCharge,
  }: ResolveClaimWithOutcomeInput): Promise<Result<void>> {
    return mapResult(
      await this.client.request<null>('POST', `/admin/claims/${enc(claimId)}/resolve`, {
        json: {
          resolution,
          outcome,
          amount: amount?.cents ?? null,
          allyCharge: allyCharge?.cents ?? null,
        },
      }),
      done,
    );
  }

  claimEvidence(evidenceId: string): Promise<Response> {
    return this.client.raw('GET', `/claims/evidence/${enc(evidenceId)}`, { timeoutMs: 60_000 });
  }

  // ---- M-04 · Contracargos ------------------------------------------------------------------

  async listDisputes(query: DisputeQuery = {}): Promise<DisputeList> {
    const data = await this.client.read<Json<DisputeList>>('/admin/disputes', {
      query: {
        status: query.status,
        due: query.due,
        q: query.q || undefined,
        page: query.page,
        perPage: query.perPage,
      },
    });
    return reviveDisputeList(data);
  }

  async getDispute(id: string): Promise<DisputeRow | null> {
    const data = await this.client.readOrNull<Json<DisputeRow>>(`/admin/disputes/${enc(id)}`);
    return data ? reviveDisputeRow(data) : null;
  }

  async changeDisputeStatus(input: {
    readonly disputeId: string;
    readonly status: 'submitted' | 'won' | 'lost';
    readonly note: string;
  }): Promise<Result<void>> {
    return mapResult(
      await this.client.request<null>('POST', `/admin/disputes/${enc(input.disputeId)}/status`, {
        json: { status: input.status, note: input.note },
      }),
      done,
    );
  }

  disputeEvidence(id: string): Promise<Response> {
    return this.client.raw('GET', `/admin/disputes/${enc(id)}/evidence`, { timeoutMs: 60_000 });
  }

  // ---- M-06 · Antifraude de la CLABE --------------------------------------------------------

  async payoutStatus(allyId?: AllyId): Promise<PayoutRisk | null> {
    const data = await this.client.readOrNull<Json<PayoutRisk>>('/ally/payout-status', {
      query: { allyId },
    });
    return data ? revivePayoutRisk(data) : null;
  }

  async payoutHolds(): Promise<readonly PayoutRisk[]> {
    const data = await this.client.read<Json<PayoutRisk>[]>('/admin/payout-holds');
    return data.map(revivePayoutRisk);
  }

  async releaseHold(holdId: string, note: string): Promise<Result<void>> {
    return mapResult(
      await this.client.request<null>('POST', `/admin/payout-holds/${enc(holdId)}/release`, {
        json: { note },
      }),
      done,
    );
  }

  async blocklist(): Promise<readonly BlocklistEntry[]> {
    const data = await this.client.read<Json<BlocklistEntry>[]>('/admin/clabe-blocklist');
    return data.map(reviveBlocklistEntry);
  }

  blockClabe(clabe: string, reason: string): Promise<Result<{ readonly id: string }>> {
    return this.client.request<{ id: string }>('POST', '/admin/clabe-blocklist', {
      json: { clabe, reason },
    });
  }

  async unblockClabe(id: string): Promise<Result<void>> {
    return mapResult(
      await this.client.request<null>('DELETE', `/admin/clabe-blocklist/${enc(id)}`),
      done,
    );
  }

  // ---- M-07 · Bandeja de salida -------------------------------------------------------------

  async listEmails(query: EmailQuery = {}): Promise<EmailList> {
    const data = await this.client.read<Json<EmailList>>('/admin/emails', {
      query: {
        status: query.status,
        kind: query.kind || undefined,
        q: query.q || undefined,
        page: query.page,
        perPage: query.perPage,
      },
    });
    return reviveEmailList(data);
  }

  async getEmail(id: number): Promise<EmailDetail | null> {
    const data = await this.client.readOrNull<Json<EmailDetail>>(`/admin/emails/${id}`);
    return data ? reviveEmailDetail(data) : null;
  }

  async resendEmail(id: number): Promise<Result<void>> {
    return mapResult(await this.client.request<null>('POST', `/admin/emails/${id}/resend`), done);
  }

  // ---- Desarrollo ---------------------------------------------------------------------------

  async simulateChargeback(folio: string): Promise<Result<{ readonly outcome: string }>> {
    return mapResult(
      await this.client.request<{ outcome: string }>(
        'POST',
        `/dev/checkout/${enc(folio)}/chargeback`,
        { json: {} },
      ),
      (data) => ({ outcome: data.outcome }),
    );
  }

  async mailOutage(): Promise<boolean | null> {
    const data = await this.client.readOrNull<{ down: boolean }>('/dev/mail/outage');
    return data ? data.down : null;
  }

  async setMailOutage(down: boolean): Promise<Result<void>> {
    return mapResult(
      await this.client.request<{ down: boolean }>('PUT', '/dev/mail/outage', { json: { down } }),
      done,
    );
  }
}
