import type { AllyStatus } from '@/domain/ally/ally-profile';
import type {
  AdminCounts,
  AdminReader,
  AllyApplicationView,
  ClaimView,
  DuePayoutGroup,
  PaymentAnomalyView,
  RefundView,
} from '@/application/read-models/admin';
import type { ApiClient } from './api-client';
import {
  reviveApplicationView,
  reviveClaimView,
  reviveDuePayoutGroup,
  revivePaymentAnomalyView,
  reviveRefundView,
  type Json,
} from './revive';

/**
 * Lectura del panel de administración vía API (todas exigen sesión de administrador).
 * La API usa su propio reloj y sus propias reglas: `counts` y `listDuePayouts` ignoran `now` y las horas de espera.
 */
export class ApiAdminReader implements AdminReader {
  constructor(private readonly client: ApiClient) {}

  counts(_now: Date, _payoutDelayHours: number): Promise<AdminCounts> {
    return this.client.read<AdminCounts>('/admin/counts');
  }

  async listApplications(statuses: readonly AllyStatus[]): Promise<readonly AllyApplicationView[]> {
    const data = await this.client.read<Json<AllyApplicationView>[]>('/admin/applications', {
      query: { status: statuses },
    });
    return data.map(reviveApplicationView);
  }

  async listPendingRefunds(): Promise<readonly RefundView[]> {
    const data = await this.client.read<Json<RefundView>[]>('/admin/refunds/pending');
    return data.map(reviveRefundView);
  }

  async listPaymentAnomalies(): Promise<readonly PaymentAnomalyView[]> {
    const data = await this.client.read<Json<PaymentAnomalyView>[]>('/admin/payments/anomalies');
    return data.map(revivePaymentAnomalyView);
  }

  async listClaims(status: 'open' | 'resolved'): Promise<readonly ClaimView[]> {
    const data = await this.client.read<Json<ClaimView>[]>('/admin/claims', { query: { status } });
    return data.map(reviveClaimView);
  }

  async listDuePayouts(_now: Date, _payoutDelayHours: number): Promise<readonly DuePayoutGroup[]> {
    const data = await this.client.read<Json<DuePayoutGroup>[]>('/admin/payouts/due');
    return data.map(reviveDuePayoutGroup);
  }
}
