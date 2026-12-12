import { describe, expect, it } from 'vitest';
import { formatRejectionReason, parseRejectionReason } from '@/application/read-models/panels';
import { Money } from '@/domain/shared/money';
import { errorBody, FakeApi, fakeToken, okData } from '../../../../tests/support/fake-api';
import { ApiClient, ApiError } from '../api-client';
import { ApiPanels } from './api-panels';

function panelsFor(api: FakeApi) {
  return new ApiPanels(
    new ApiClient({
      baseUrl: 'http://api.test',
      tokenProvider: fakeToken('tok-1'),
      fetch: api.fetch,
    }),
  );
}

const kpis = {
  requests: 10,
  accepted: 8,
  paid: 6,
  completed: 4,
  gmv: 4680000,
  commission: 842400,
  acceptanceRate: 0.8,
  avgResponseMinutes: 95.5,
  expired: 1,
  cancelled: 1,
  claims: 1,
  claimsPer100: 25,
  refundsCount: 1,
  refundsAmount: 780000,
  averageRating: 5,
  reviews: 2,
};

const bookingRow = {
  id: 'b1',
  folio: 'CCMX-7K3Q9P2D',
  status: 'confirmed',
  createdAt: '2027-01-02T18:00:00.000Z',
  startsAt: '2027-02-10T01:00:00.000Z',
  endsAt: '2027-02-10T04:00:00.000Z',
  guests: 6,
  total: 780000,
  commission: 140400,
  allyPayout: 639600,
  acceptanceDeadline: '2027-01-03T18:00:00.000Z',
  paymentDeadline: null,
  paidAt: '2027-01-03T10:00:00.000Z',
  cancelledAt: null,
  cancelledBy: null,
  diner: { id: 'd1', fullName: 'Valeria Moreno', email: 'v@example.test' },
  ally: { id: 'a1', displayName: 'Mariana Ortega', slug: 'mariana-ortega', type: 'chef' },
  package: { id: 'p1', name: { es: 'Paquete VIP', en: 'VIP Package' } },
  zone: { id: 'z1', slug: 'sayulita', name: 'Sayulita' },
  hasOpenClaim: false,
  hasReview: true,
};

describe('ApiPanels · administración', () => {
  it('overview pide el periodo y reconstruye montos y tasas', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/overview',
      okData({
        range: { from: '2027-01-01', to: '2027-01-30' },
        previousRange: { from: '2026-12-02', to: '2026-12-31' },
        current: kpis,
        previous: { ...kpis, gmv: 0, acceptanceRate: null, averageRating: null },
        byZone: [
          {
            zoneId: 'z1',
            zoneSlug: 'sayulita',
            zoneName: 'Sayulita',
            requests: 3,
            paid: 2,
            gmv: 1560000,
          },
        ],
        byAllyType: [{ type: 'chef', requests: 3, paid: 2, gmv: 1560000 }],
        supply: { approvedAllies: 5, publishedAllies: 4, pendingApplications: 1 },
      }),
    );

    const overview = await panelsFor(api).overview({ from: '2027-01-01', to: '2027-01-30' });

    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({
      from: '2027-01-01',
      to: '2027-01-30',
    });
    expect(api.calls[0]!.headers.get('Authorization')).toBe('Bearer tok-1');
    expect(overview.current.gmv).toEqual(Money.fromCents(4680000));
    expect(overview.current.averageRating).toBe(5);
    expect(overview.previous.acceptanceRate).toBeNull();
    expect(overview.byZone[0]?.gmv).toEqual(Money.pesos(15600));
  });

  it('timeseries manda medida y agrupación', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/timeseries',
      okData({
        metric: 'gmv',
        granularity: 'week',
        from: '2027-01-01',
        to: '2027-01-30',
        points: [],
      }),
    );
    await panelsFor(api).timeseries('gmv', {
      from: '2027-01-01',
      to: '2027-01-30',
      granularity: 'week',
    });
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({
      metric: 'gmv',
      granularity: 'week',
      from: '2027-01-01',
      to: '2027-01-30',
    });
  });

  it('una tabla manda paginación, búsqueda, orden y filtros (sin los vacíos) y reconstruye las filas', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/bookings',
      okData({ items: [bookingRow], total: 41, page: 2, perPage: 25 }),
    );

    const page = await panelsFor(api).table('bookings', {
      page: 2,
      perPage: 25,
      q: '  CCMX  ',
      sort: 'startsAt',
      dir: 'desc',
      from: '2027-02-01',
      filters: { status: 'confirmed', zone: '', allyType: undefined },
    });

    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({
      q: 'CCMX',
      sort: 'startsAt',
      dir: 'desc',
      from: '2027-02-01',
      page: '2',
      perPage: '25',
      status: 'confirmed',
    });
    expect(page.total).toBe(41);
    expect(page.items[0]?.total).toEqual(Money.fromCents(780000));
    expect(page.items[0]?.startsAt).toEqual(new Date('2027-02-10T01:00:00.000Z'));
    expect(page.items[0]?.paymentDeadline).toBeNull();
  });

  it('la bitácora conserva el detalle y el actor (o null si fue el sistema)', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/audit',
      okData({
        items: [
          {
            id: 7,
            actor: { id: 'u1', fullName: 'Equipo', role: 'admin' },
            action: 'user.role_change',
            entity: 'user',
            entityId: 'u2',
            detail: { from: 'diner', to: 'editor' },
            createdAt: '2027-01-10T18:00:00.000Z',
          },
          {
            id: 8,
            actor: null,
            action: 'payment.anomaly',
            entity: 'booking',
            entityId: 'CCMX-1',
            detail: {},
            createdAt: '2027-01-10T18:00:00.000Z',
          },
        ],
        total: 2,
        page: 1,
        perPage: 25,
      }),
    );
    const page = await panelsFor(api).table('audit', {});
    expect(page.items[0]?.detail).toEqual({ from: 'diner', to: 'editor' });
    expect(page.items[0]?.actor?.role).toBe('admin');
    expect(page.items[1]?.actor).toBeNull();
  });

  it('un monto con decimales rompe el contrato (nunca se redondea)', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/refunds',
      okData({
        items: [{ ...bookingRow, amount: 78.5, allyCharge: 0 }],
        total: 1,
        page: 1,
        perPage: 25,
      }),
    );
    await expect(panelsFor(api).table('refunds', {})).rejects.toBeInstanceOf(ApiError);
  });

  it('la línea de tiempo de un folio inexistente es null', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/bookings/CCMX-NOPE/timeline',
      errorBody(404, 'not_found'),
    );
    expect(await panelsFor(api).timeline('CCMX-NOPE')).toBeNull();
  });

  it('la línea de tiempo reconstruye fechas y actores', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/bookings/CCMX-1/timeline',
      okData({
        booking: { id: 'b1', folio: 'CCMX-1', status: 'completed' },
        events: [
          {
            at: '2027-01-02T18:00:00.000Z',
            kind: 'booking.requested',
            actor: { id: 'd1', fullName: 'Valeria', role: 'diner' },
            detail: { guests: 6, total: 780000 },
          },
        ],
      }),
    );
    const timeline = await panelsFor(api).timeline('CCMX-1');
    expect(timeline?.events[0]?.at).toEqual(new Date('2027-01-02T18:00:00.000Z'));
    expect(timeline?.events[0]?.actor?.fullName).toBe('Valeria');
  });

  it('cambiar un rol manda PUT con el rol y devuelve el error de negocio tal cual', async () => {
    const api = new FakeApi()
      .on(
        'PUT /panel/admin/users/u2/role',
        okData({ id: 'u2', role: 'editor', previousRole: 'diner' }),
      )
      .on('PUT /panel/admin/users/u1/role', errorBody(403, 'forbidden'));
    const panels = panelsFor(api);

    const ok = await panels.changeUserRole('u2', 'editor');
    expect(ok).toEqual({ ok: true, value: { id: 'u2', role: 'editor', previousRole: 'diner' } });
    expect(api.calls[0]!.json).toEqual({ role: 'editor' });

    const denied = await panels.changeUserRole('u1', 'admin');
    expect(denied.ok).toBe(false);
    if (!denied.ok) expect(denied.error.code).toBe('forbidden');
  });

  it('la cola reconstruye montos y fechas, con la hora del evento de una asistencia sin confirmar', async () => {
    const base = {
      detail: null,
      ageHours: 3,
      slaHours: 24,
      overdue: false,
      since: '2027-01-10T15:00:00.000Z',
    };
    const api = new FakeApi().on(
      'GET /panel/admin/queue',
      okData({
        items: [
          {
            ...base,
            kind: 'attendance_unconfirmed',
            id: 'b1',
            reference: 'CCMX-7K3Q9P2D',
            title: 'Mariana Ortega',
            detail: 'mariana@example.test · +52 322 000 0000',
            amount: null,
            ageHours: 12.5,
            slaHours: 12,
            overdue: true,
            since: '2027-02-09T13:00:00.000Z',
            startsAt: '2027-02-10T01:00:00.000Z',
          },
          {
            ...base,
            kind: 'refund',
            id: 'r1',
            reference: 'CCMX-2',
            title: 'cancelled_by_diner:full',
            amount: 780000,
            startsAt: null,
          },
        ],
        counts: {
          ally_application: 0,
          claim: 0,
          payment_anomaly: 0,
          refund: 1,
          payout: 0,
          attendance_unconfirmed: 1,
        },
      }),
    );

    const queue = await panelsFor(api).queue();

    const [attendance, refund] = queue.items;
    expect(attendance).toMatchObject({
      kind: 'attendance_unconfirmed',
      reference: 'CCMX-7K3Q9P2D',
      title: 'Mariana Ortega',
      amount: null,
      ageHours: 12.5,
      slaHours: 12,
      overdue: true,
      since: new Date('2027-02-09T13:00:00.000Z'),
      startsAt: new Date('2027-02-10T01:00:00.000Z'),
    });
    expect(refund?.amount).toEqual(Money.fromCents(780000));
    expect(refund?.startsAt).toBeNull();
    expect(queue.counts.attendance_unconfirmed).toBe(1);
  });

  it('una hora de evento que no es fecha rompe el contrato de la cola', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/queue',
      okData({
        items: [
          {
            kind: 'attendance_unconfirmed',
            id: 'b1',
            reference: 'CCMX-1',
            title: 'Mariana',
            detail: null,
            amount: null,
            since: '2027-02-09T13:00:00.000Z',
            ageHours: 1,
            slaHours: 12,
            overdue: false,
            startsAt: 'mañana',
          },
        ],
        counts: {},
      }),
    );
    await expect(panelsFor(api).queue()).rejects.toBeInstanceOf(ApiError);
  });

  it('la exportación no manda paginación y devuelve la respuesta cruda', async () => {
    const api = new FakeApi().on(
      'GET /panel/admin/users/export',
      () =>
        new Response('﻿id,nombre\r\n', { headers: { 'Content-Type': 'text/csv; charset=utf-8' } }),
    );
    const response = await panelsFor(api).exportAdminTable('users', {
      page: 3,
      perPage: 50,
      filters: { role: 'ally' },
    });
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({ role: 'ally' });
    expect(response.headers.get('Content-Type')).toContain('text/csv');
  });
});

describe('ApiPanels · aliado', () => {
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
    dietaryRestrictions: null,
    acceptanceDeadline: '2027-01-11T18:00:00.000Z',
    paymentDeadline: null,
    dinerLocale: 'es',
    notes: null,
    dishes: [],
    allergens: [],
    allergySeverity: 'none',
    allergiesConfirmedAt: null,
    attendanceConfirmedAt: null,
    onTheWayAt: '2027-02-10T00:10:00.000Z',
    startedAt: null,
    finishedAt: null,
    rejectionReason: null,
  };

  it('hoy: reconstruye las horas del check-in de cada reserva', async () => {
    const api = new FakeApi().on(
      'GET /panel/ally/today',
      okData({
        allyId: 'a1',
        displayName: 'Mariana',
        status: 'approved',
        published: true,
        pending: [],
        awaitingPayment: [],
        upcoming: [{ ...item, status: 'confirmed' }],
        tasks: [],
      }),
    );
    const today = await panelsFor(api).allyToday();
    expect(today?.upcoming[0]?.onTheWayAt).toEqual(new Date('2027-02-10T00:10:00.000Z'));
    expect(today?.upcoming[0]?.allergens).toEqual([]);
  });

  it('hoy: el administrador puede pedir el de otro aliado con allyId', async () => {
    const api = new FakeApi().on(
      'GET /panel/ally/today',
      okData({
        allyId: 'a1',
        displayName: 'Mariana',
        status: 'approved',
        published: true,
        pending: [item],
        awaitingPayment: [],
        upcoming: [],
        tasks: [{ key: 'missing_gallery_photos' }],
      }),
    );
    const today = await panelsFor(api).allyToday({ allyId: 'a1' });
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({ allyId: 'a1' });
    expect(today?.pending[0]?.acceptanceDeadline).toEqual(new Date('2027-01-11T18:00:00.000Z'));
    expect(today?.pending[0]?.allyPayout).toEqual(Money.fromCents(639600));
  });

  it('resumen: el administrador pide de quién es un panel con allyId', async () => {
    const api = new FakeApi().on(
      'GET /panel/ally/summary',
      okData({
        allyId: 'a1',
        displayName: 'Mariana Ortega',
        type: 'chef',
        status: 'hidden',
        published: true,
        publishedAt: '2026-11-01T18:00:00.000Z',
      }),
    );
    const summary = await panelsFor(api).allySummary({ allyId: 'a1' });
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({ allyId: 'a1' });
    expect(summary).toEqual({
      allyId: 'a1',
      displayName: 'Mariana Ortega',
      type: 'chef',
      status: 'hidden',
      published: true,
      publishedAt: new Date('2026-11-01T18:00:00.000Z'),
    });
  });

  it('resumen: un aliado inexistente (404) es null y un aliado ajeno (403) es un error', async () => {
    const api = new FakeApi().on('GET /panel/ally/summary', (call) =>
      call.query.get('allyId') === 'nope'
        ? errorBody(404, 'not_found')
        : errorBody(403, 'forbidden'),
    );
    const panels = panelsFor(api);
    expect(await panels.allySummary({ allyId: 'nope' })).toBeNull();
    await expect(panels.allySummary({ allyId: 'other' })).rejects.toMatchObject({
      code: 'forbidden',
    });
  });

  it('sin perfil de aliado (404) es null', async () => {
    const api = new FakeApi().on('GET /panel/ally/today', errorBody(404, 'not_found'));
    expect(await panelsFor(api).allyToday()).toBeNull();
  });

  it('ganancias reconstruye el resumen, los renglones y los pagos', async () => {
    const api = new FakeApi().on(
      'GET /panel/ally/earnings',
      okData({
        payoutDelayHours: 48,
        summary: {
          gross: 780000,
          commission: 140400,
          allyPayout: 639600,
          pendingCharges: 0,
          paid: 0,
          pending: 639600,
          nextPayoutAt: '2027-02-12T04:00:00.000Z',
        },
        items: [
          {
            bookingId: 'b1',
            folio: 'CCMX-1',
            status: 'completed',
            startsAt: '2027-02-10T01:00:00.000Z',
            endsAt: '2027-02-10T04:00:00.000Z',
            packageName: { es: 'VIP', en: 'VIP' },
            guests: 6,
            total: 780000,
            commission: 140400,
            allyPayout: 639600,
            payoutStatus: 'waiting',
            estimatedPayoutAt: '2027-02-12T04:00:00.000Z',
            payoutId: null,
            paidAt: null,
          },
        ],
        charges: [],
        payouts: [],
      }),
    );
    const earnings = await panelsFor(api).allyEarnings({ from: '2027-02-01' });
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({ from: '2027-02-01' });
    expect(earnings?.summary.nextPayoutAt).toEqual(new Date('2027-02-12T04:00:00.000Z'));
    expect(earnings?.items[0]?.payoutStatus).toBe('waiting');
  });

  it('estadísticas y reseñas aceptan cifras exactas sin decimales', async () => {
    const api = new FakeApi()
      .on(
        'GET /panel/ally/stats',
        okData({
          range: { from: '2026-10-13', to: '2027-01-10' },
          requests: 2,
          accepted: 2,
          rejected: 0,
          expired: 0,
          completed: 1,
          cancelledByAlly: 0,
          cancelledByDiner: 0,
          acceptanceRate: 1,
          avgResponseMinutes: 60,
          rating: { average: 5, count: 1 },
          earnings: 639600,
          benchmark: { acceptanceRate: null, avgResponseMinutes: null, averageRating: null },
          rejectionReasons: [],
        }),
      )
      .on(
        'GET /panel/ally/reviews',
        okData({
          items: [],
          total: 0,
          page: 1,
          perPage: 10,
          summary: { average: null, count: 0, distribution: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 } },
        }),
      );
    const panels = panelsFor(api);
    const stats = await panels.allyStats({});
    expect(stats?.acceptanceRate).toBe(1);
    expect(stats?.earnings).toEqual(Money.fromCents(639600));
    const reviews = await panels.allyReviews({ page: 1, perPage: 10 });
    expect(reviews?.summary.average).toBeNull();
    expect(Object.fromEntries(api.calls[1]!.query)).toEqual({ page: '1', perPage: '10' });
  });
});

describe('motivo de rechazo', () => {
  it('se guarda como «código: texto» y se lee de vuelta', () => {
    expect(formatRejectionReason('unavailable', '  Tengo otro evento ')).toBe(
      'unavailable: Tengo otro evento',
    );
    expect(formatRejectionReason('location', '')).toBe('location');
    expect(parseRejectionReason('unavailable: Tengo otro evento')).toEqual({
      code: 'unavailable',
      text: 'Tengo otro evento',
    });
    expect(parseRejectionReason('lead_time')).toEqual({ code: 'lead_time', text: '' });
  });

  it('un motivo libre de antes cuenta como «otro»', () => {
    expect(parseRejectionReason('No puedo ese día')).toEqual({
      code: 'other',
      text: 'No puedo ese día',
    });
    expect(parseRejectionReason(null)).toBeNull();
  });
});
