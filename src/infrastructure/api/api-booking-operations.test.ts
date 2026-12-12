import { describe, expect, it } from 'vitest';
import type { Actor } from '@/application/actor';
import { Money } from '@/domain/shared/money';
import type { BookingId } from '@/domain/shared/types';
import { errorBody, FakeApi, fakeToken, okData } from '../../../tests/support/fake-api';
import { ApiBookingOperations } from './api-booking-operations';
import { ApiClient, ApiError } from './api-client';

function operationsFor(api: FakeApi, token: string | null = 'tok-1') {
  return new ApiBookingOperations(
    new ApiClient({
      baseUrl: 'http://api.test',
      tokenProvider: fakeToken(token),
      fetch: api.fetch,
    }),
  );
}

const ally: Actor = { userId: 'u-ally' as never, role: 'ally' };
const bookingId = '00000000-0000-4000-8000-0000000000e1' as BookingId;

const availability = {
  allyId: 'a1',
  timezone: 'America/Mexico_City',
  from: '2027-01-10',
  to: '2027-03-11',
  earliestStartsAt: '2027-01-12T18:00:00.000Z',
  maxEventsPerWeek: 3,
  windows: [{ isoWeekday: 3, start: '12:00', end: '24:00' }],
  blockedDates: ['2027-01-20'],
  busy: [{ startsAt: '2027-01-15T01:00:00.000Z', endsAt: '2027-01-15T05:00:00.000Z' }],
  fullWeeks: ['2027-01-11'],
};

const item = {
  bookingId: 'b1',
  folio: 'CCMX-1',
  status: 'requested',
  startsAt: '2027-02-10T01:00:00.000Z',
  endsAt: '2027-02-10T04:00:00.000Z',
  guests: 6,
  packageName: { es: 'VIP', en: 'VIP' },
  dinerName: 'Valeria Moreno',
  zoneName: 'Sayulita',
  address: 'Calle del Mar 12',
  total: 780000,
  allyPayout: 639600,
  dietaryRestrictions: 'Cacahuate: anafilaxia',
  acceptanceDeadline: '2027-01-11T18:00:00.000Z',
  paymentDeadline: null,
  dinerLocale: 'en',
  notes: 'Cumpleaños sorpresa',
  dishes: [
    {
      courseName: { es: 'Plato fuerte', en: 'Main' },
      dishName: { es: 'Pesca del día', en: 'Catch of the day' },
    },
  ],
  allergens: ['peanut'],
  allergySeverity: 'severe',
  allergiesConfirmedAt: null,
  attendanceConfirmedAt: null,
  onTheWayAt: null,
  startedAt: null,
  finishedAt: null,
  rejectionReason: null,
};

const template = {
  id: 't1',
  purpose: 'rejection',
  name: 'Sin fecha',
  reasonCode: 'unavailable',
  body: { es: 'Esa fecha ya la tengo ocupada.', en: 'I am already booked that day.' },
  createdAt: '2027-01-01T18:00:00.000Z',
  updatedAt: '2027-01-02T18:00:00.000Z',
};

describe('ApiBookingOperations · disponibilidad', () => {
  it('es pública (sin token), manda el rango y reconstruye fechas', async () => {
    const api = new FakeApi().on('GET /allies/a1/availability', okData(availability));
    const result = await operationsFor(api).availability('a1', { from: '2027-01-10' });

    expect(api.calls[0]?.headers.get('Authorization')).toBeNull();
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({ from: '2027-01-10' });
    expect(result?.earliestStartsAt).toEqual(new Date('2027-01-12T18:00:00.000Z'));
    expect(result?.busy[0]?.endsAt).toEqual(new Date('2027-01-15T05:00:00.000Z'));
    expect(result?.windows).toEqual([{ isoWeekday: 3, start: '12:00', end: '24:00' }]);
    expect(result?.fullWeeks).toEqual(['2027-01-11']);
  });

  it('un aliado que no es reservable (404) es null', async () => {
    const api = new FakeApi().on('GET /allies/a1/availability', errorBody(404, 'not_found'));
    expect(await operationsFor(api).availability('a1')).toBeNull();
  });

  it('una fecha fuera de contrato rompe la lectura', async () => {
    const api = new FakeApi().on(
      'GET /allies/a1/availability',
      okData({ ...availability, blockedDates: ['20/01/2027'] }),
    );
    await expect(operationsFor(api).availability('a1')).rejects.toBeInstanceOf(ApiError);
    const badInstant = new FakeApi().on(
      'GET /allies/a1/availability',
      okData({ ...availability, earliestStartsAt: 'mañana' }),
    );
    await expect(operationsFor(badInstant).availability('a1')).rejects.toBeInstanceOf(ApiError);
  });
});

describe('ApiBookingOperations · check-in', () => {
  it('manda el paso a la reserva (por su UUID) y reconstruye las horas', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${bookingId}/check-in`,
      okData({
        step: 'on_the_way',
        at: '2027-02-09T22:10:00.000Z',
        checkIn: {
          attendanceConfirmedAt: '2027-02-09T22:10:00.000Z',
          onTheWayAt: '2027-02-09T22:10:00.000Z',
          startedAt: null,
          finishedAt: null,
        },
      }),
    );
    const result = await operationsFor(api).checkIn({ bookingId, actor: ally, step: 'on_the_way' });

    expect(api.calls[0]?.json).toEqual({ step: 'on_the_way' });
    expect(api.calls[0]?.headers.get('Authorization')).toBe('Bearer tok-1');
    if (!result.ok) throw new Error('debía salir bien');
    expect(result.value.at).toEqual(new Date('2027-02-09T22:10:00.000Z'));
    expect(result.value.checkIn.startedAt).toBeNull();
  });

  it('los errores de negocio vuelven como Result', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${bookingId}/check-in`,
      errorBody(422, 'check_in_out_of_order'),
    );
    const result = await operationsFor(api).checkIn({ bookingId, actor: ally, step: 'finished' });
    expect(result.ok ? null : result.error.code).toBe('check_in_out_of_order');
  });

  it('un paso desconocido en la respuesta rompe el contrato', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${bookingId}/check-in`,
      okData({ step: 'arrived', at: '2027-02-09T22:10:00.000Z', checkIn: {} }),
    );
    await expect(
      operationsFor(api).checkIn({ bookingId, actor: ally, step: 'started' }),
    ).rejects.toBeInstanceOf(ApiError);
  });
});

describe('ApiBookingOperations · bandeja del aliado', () => {
  it('reconstruye los cuatro grupos con el detalle completo', async () => {
    const api = new FakeApi().on(
      'GET /panel/ally/requests',
      okData({ pending: [item], awaitingPayment: [], upcoming: [], history: [] }),
    );
    const requests = await operationsFor(api).allyRequests({ allyId: 'a1' });

    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({ allyId: 'a1' });
    const first = requests?.pending[0];
    expect(first?.allyPayout).toEqual(Money.fromCents(639600));
    expect(first?.allergens).toEqual(['peanut']);
    expect(first?.allergySeverity).toBe('severe');
    expect(first?.dinerLocale).toBe('en');
    expect(first?.dishes[0]?.dishName.en).toBe('Catch of the day');
  });

  it('sin perfil (404) es null; un monto en pesos rompe el contrato', async () => {
    const missing = new FakeApi().on('GET /panel/ally/requests', errorBody(404, 'not_found'));
    expect(await operationsFor(missing).allyRequests()).toBeNull();

    const bad = new FakeApi().on(
      'GET /panel/ally/requests',
      okData({
        pending: [{ ...item, total: 7800.5 }],
        awaitingPayment: [],
        upcoming: [],
        history: [],
      }),
    );
    await expect(operationsFor(bad).allyRequests()).rejects.toBeInstanceOf(ApiError);
  });

  it('un alérgeno desconocido rompe el contrato', async () => {
    const api = new FakeApi().on(
      'GET /panel/ally/requests',
      okData({
        pending: [{ ...item, allergens: ['chocolate'] }],
        awaitingPayment: [],
        upcoming: [],
        history: [],
      }),
    );
    await expect(operationsFor(api).allyRequests()).rejects.toBeInstanceOf(ApiError);
  });
});

describe('ApiBookingOperations · plantillas de mensaje', () => {
  it('lista y reconstruye las plantillas', async () => {
    const api = new FakeApi().on('GET /ally/message-templates', okData([template]));
    const [first] = await operationsFor(api).listTemplates();
    expect(first).toMatchObject({ id: 't1', reasonCode: 'unavailable', name: 'Sin fecha' });
    expect(first?.updatedAt).toEqual(new Date('2027-01-02T18:00:00.000Z'));
  });

  it('crea con POST y edita con PUT (sin mandar el id en el cuerpo)', async () => {
    const body = { name: 'Zona', reasonCode: 'location' as const, body: { es: 'Lejos', en: '' } };
    const api = new FakeApi()
      .on('POST /ally/message-templates', okData({ id: 't9' }, 201))
      .on('PUT /ally/message-templates/t1', okData({ id: 't1' }));
    const operations = operationsFor(api);

    expect(await operations.saveTemplate({ id: null, ...body })).toEqual({
      ok: true,
      value: { id: 't9' },
    });
    expect(await operations.saveTemplate({ id: 't1', ...body })).toEqual({
      ok: true,
      value: { id: 't1' },
    });
    expect(api.calls.map((c) => c.json)).toEqual([body, body]);
  });

  it('borrar y los errores de validación vuelven como Result', async () => {
    const api = new FakeApi()
      .on('DELETE /ally/message-templates/t1', okData(null))
      .on(
        'POST /ally/message-templates',
        errorBody(422, 'validation_failed', 'Máximo 20', { field: 'limit' }),
      );
    const operations = operationsFor(api);
    expect(await operations.deleteTemplate('t1')).toEqual({ ok: true, value: undefined });
    const failed = await operations.saveTemplate({
      id: null,
      name: 'x',
      reasonCode: null,
      body: { es: 'x', en: '' },
    });
    expect(failed.ok ? null : failed.error.details).toEqual({ field: 'limit' });
  });

  it('un motivo fuera de la lista rompe el contrato', async () => {
    const api = new FakeApi().on(
      'GET /ally/message-templates',
      okData([{ ...template, reasonCode: 'tired' }]),
    );
    await expect(operationsFor(api).listTemplates()).rejects.toBeInstanceOf(ApiError);
  });
});
