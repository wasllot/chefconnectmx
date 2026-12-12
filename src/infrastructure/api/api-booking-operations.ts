import type {
  AllyAvailability,
  AllyRequests,
  BookingOperations,
  CheckInInput,
  CheckInResult,
  MessageTemplate,
  SaveTemplateInput,
} from '@/application/ports/booking-operations';
import {
  REJECTION_REASONS,
  type AllyBookingItem,
  type AllyScope,
} from '@/application/read-models/panels';
import { isCheckInStep, type CheckInTimes } from '@/domain/booking/operations';
import type { Result } from '@/domain/shared/result';
import { ApiError, mapResult, type ApiClient } from './api-client';
import { reviveAllyBookingItem } from './panels/revive-panels';
import { toDate, toDateOrNull, type Json } from './revive';

const enc = encodeURIComponent;
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const TIME = /^\d{2}:\d{2}$/;

type Raw = Readonly<Record<string, unknown>>;

const invalid = (what: string, value: unknown): never => {
  throw new ApiError(
    'invalid_response',
    `Respuesta de la API fuera de contrato: ${what} (${JSON.stringify(value)})`,
  );
};

const record = (value: unknown, what: string): Raw =>
  typeof value === 'object' && value !== null && !Array.isArray(value)
    ? (value as Raw)
    : invalid(what, value);

const array = (value: unknown, what: string): readonly unknown[] =>
  Array.isArray(value) ? value : invalid(what, value);

const localDate = (value: unknown, what: string): string =>
  typeof value === 'string' && DATE.test(value) ? value : invalid(what, value);

// ---- Reconstrucción --------------------------------------------------------------------------------

export function reviveAvailability(raw: unknown): AllyAvailability {
  const r = record(raw, 'availability');
  return {
    allyId: String(r['allyId']),
    timezone: String(r['timezone'] ?? 'America/Mexico_City'),
    from: localDate(r['from'], 'availability.from'),
    to: localDate(r['to'], 'availability.to'),
    earliestStartsAt: toDate(r['earliestStartsAt'], 'availability.earliestStartsAt'),
    maxEventsPerWeek: Number(r['maxEventsPerWeek']),
    windows: array(r['windows'], 'availability.windows').map((value) => {
      const w = record(value, 'availability.window');
      const isoWeekday = Number(w['isoWeekday']);
      if (!Number.isInteger(isoWeekday) || isoWeekday < 1 || isoWeekday > 7) {
        invalid('availability.window.isoWeekday', w['isoWeekday']);
      }
      if (typeof w['start'] !== 'string' || !TIME.test(w['start'])) {
        invalid('availability.window.start', w['start']);
      }
      if (typeof w['end'] !== 'string' || !TIME.test(w['end'])) {
        invalid('availability.window.end', w['end']);
      }
      return { isoWeekday, start: String(w['start']), end: String(w['end']) };
    }),
    blockedDates: array(r['blockedDates'], 'availability.blockedDates').map((d) =>
      localDate(d, 'availability.blockedDates'),
    ),
    busy: array(r['busy'], 'availability.busy').map((value) => {
      const e = record(value, 'availability.busy');
      return {
        startsAt: toDate(e['startsAt'], 'availability.busy.startsAt'),
        endsAt: toDate(e['endsAt'], 'availability.busy.endsAt'),
      };
    }),
    fullWeeks: array(r['fullWeeks'], 'availability.fullWeeks').map((d) =>
      localDate(d, 'availability.fullWeeks'),
    ),
  };
}

function reviveCheckInTimes(raw: unknown): CheckInTimes {
  const r = record(raw, 'checkIn');
  return {
    attendanceConfirmedAt: toDateOrNull(
      r['attendanceConfirmedAt'],
      'checkIn.attendanceConfirmedAt',
    ),
    onTheWayAt: toDateOrNull(r['onTheWayAt'], 'checkIn.onTheWayAt'),
    startedAt: toDateOrNull(r['startedAt'], 'checkIn.startedAt'),
    finishedAt: toDateOrNull(r['finishedAt'], 'checkIn.finishedAt'),
  };
}

export function reviveCheckInResult(raw: unknown): CheckInResult {
  const r = record(raw, 'checkInResult');
  const step = r['step'];
  if (!isCheckInStep(step)) return invalid('checkIn.step', step);
  return { step, at: toDate(r['at'], 'checkIn.at'), checkIn: reviveCheckInTimes(r['checkIn']) };
}

export function reviveAllyRequests(raw: unknown): AllyRequests {
  const r = record(raw, 'allyRequests');
  const group = (key: string) =>
    array(r[key], `allyRequests.${key}`).map((item) =>
      reviveAllyBookingItem(item as Json<AllyBookingItem>),
    );
  return {
    pending: group('pending'),
    awaitingPayment: group('awaitingPayment'),
    upcoming: group('upcoming'),
    history: group('history'),
  };
}

export function reviveTemplate(raw: unknown): MessageTemplate {
  const r = record(raw, 'template');
  const body = record(r['body'], 'template.body');
  const reasonCode = r['reasonCode'];
  const reason =
    reasonCode === null || reasonCode === undefined
      ? null
      : (REJECTION_REASONS.find((code) => code === reasonCode) ??
        invalid('template.reasonCode', reasonCode));
  return {
    id: String(r['id']),
    purpose: 'rejection',
    name: String(r['name'] ?? ''),
    reasonCode: reason,
    body: { es: String(body['es'] ?? ''), en: String(body['en'] ?? '') },
    createdAt: toDate(r['createdAt'], 'template.createdAt'),
    updatedAt: toDate(r['updatedAt'], 'template.updatedAt'),
  };
}

// ---- Adaptador --------------------------------------------------------------------------------------

/** Operación de reservas sobre la API de Laravel (docs/API-F5-OPERACION.md). */
export class ApiBookingOperations implements BookingOperations {
  constructor(private readonly client: ApiClient) {}

  async availability(
    allyId: string,
    range: { readonly from?: string; readonly to?: string } = {},
  ): Promise<AllyAvailability | null> {
    const data = await this.client.readOrNull<unknown>(`/allies/${enc(allyId)}/availability`, {
      auth: 'none',
      query: { from: range.from || undefined, to: range.to || undefined },
    });
    return data === null ? null : reviveAvailability(data);
  }

  async checkIn({ bookingId, step }: CheckInInput): Promise<Result<CheckInResult>> {
    // La API acepta el UUID de la reserva donde pide `{folio}` (acuerdo 1 de docs/API.md).
    return mapResult(
      await this.client.request<unknown>('POST', `/bookings/${enc(bookingId)}/check-in`, {
        json: { step },
      }),
      reviveCheckInResult,
    );
  }

  async allyRequests(scope?: AllyScope): Promise<AllyRequests | null> {
    const data = await this.client.readOrNull<unknown>('/panel/ally/requests', {
      query: scope?.allyId ? { allyId: scope.allyId } : {},
    });
    return data === null ? null : reviveAllyRequests(data);
  }

  async listTemplates(): Promise<readonly MessageTemplate[]> {
    const data = await this.client.read<unknown>('/ally/message-templates');
    return array(data, 'templates').map(reviveTemplate);
  }

  async saveTemplate({ id, ...body }: SaveTemplateInput): Promise<Result<{ readonly id: string }>> {
    const result =
      id === null
        ? await this.client.request<{ id: string }>('POST', '/ally/message-templates', {
            json: body,
          })
        : await this.client.request<{ id: string } | null>(
            'PUT',
            `/ally/message-templates/${enc(id)}`,
            { json: body },
          );
    return mapResult(result, (data) => ({ id: data?.id ?? id ?? '' }));
  }

  async deleteTemplate(id: string): Promise<Result<void>> {
    return mapResult(
      await this.client.request<null>('DELETE', `/ally/message-templates/${enc(id)}`),
      () => undefined,
    );
  }
}
