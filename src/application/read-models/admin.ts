import type { AllyDocumentType, AllyStatus } from '@/domain/ally/ally-profile';
import type { AllyType } from '@/domain/ally/ally-type';
import type { ClaimType } from '@/domain/booking/claims';
import type { PaymentAnomaly } from '@/domain/payment/payment-policy';
import type { Money } from '@/domain/shared/money';
import type { AllyId, BookingId } from '@/domain/shared/types';

export interface AdminCounts {
  readonly pendingApplications: number;
  readonly pendingRefunds: number;
  readonly openClaims: number;
  readonly paymentAnomalies: number;
  readonly duePayoutBookings: number;
}

export interface AllyApplicationView {
  readonly allyId: AllyId;
  readonly displayName: string;
  readonly type: AllyType;
  readonly status: AllyStatus;
  readonly experienceYears: number;
  readonly languages: readonly string[];
  readonly applicantName: string;
  readonly applicantEmail: string;
  readonly applicantPhone: string;
  readonly curp: string | null;
  readonly rfc: string | null;
  readonly reviewNote: string | null;
  readonly createdAt: Date;
  readonly documents: ReadonlyArray<{
    readonly id: string;
    readonly type: AllyDocumentType;
    readonly fileName: string | null;
  }>;
}

export interface RefundView {
  readonly id: string;
  readonly bookingId: BookingId;
  readonly folio: string;
  readonly dinerName: string;
  readonly amount: Money;
  readonly allyCharge: Money;
  readonly reason: string;
  readonly createdAt: Date;
}

export interface PaymentAnomalyView {
  readonly paymentId: string;
  readonly bookingId: BookingId;
  readonly folio: string;
  readonly anomaly: PaymentAnomaly;
  readonly providerPaymentId: string;
  readonly amount: Money;
  readonly bookingTotal: Money;
  readonly dinerName: string;
  readonly createdAt: Date;
}

export interface ClaimView {
  readonly id: string;
  readonly bookingId: BookingId;
  readonly folio: string;
  readonly type: ClaimType;
  readonly description: string;
  readonly status: 'open' | 'resolved';
  readonly resolution: string | null;
  readonly openedByName: string;
  readonly allyName: string;
  readonly evidencePaths: readonly string[];
  readonly createdAt: Date;
}

export interface DuePayoutGroup {
  readonly allyId: AllyId;
  readonly allyName: string;
  readonly clabe: string | null;
  readonly gross: Money;
  /** Cargos pendientes de cobrar al aliado (comisión de pasarela por cancelar), que se descuentan al liquidar. */
  readonly pendingCharges: Money;
  readonly bookings: ReadonlyArray<{
    readonly bookingId: BookingId;
    readonly folio: string;
    readonly endedAt: Date;
    readonly allyPayout: Money;
  }>;
}

/** Lado de lectura del panel de administración. */
export interface AdminReader {
  counts(now: Date, payoutDelayHours: number): Promise<AdminCounts>;
  listApplications(statuses: readonly AllyStatus[]): Promise<readonly AllyApplicationView[]>;
  listPendingRefunds(): Promise<readonly RefundView[]>;
  listPaymentAnomalies(): Promise<readonly PaymentAnomalyView[]>;
  listClaims(status: 'open' | 'resolved'): Promise<readonly ClaimView[]>;
  listDuePayouts(now: Date, payoutDelayHours: number): Promise<readonly DuePayoutGroup[]>;
}
