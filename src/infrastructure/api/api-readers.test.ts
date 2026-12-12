import { describe, expect, it } from 'vitest';
import { Money } from '@/domain/shared/money';
import type { UserId } from '@/domain/shared/types';
import {
  aBookingView,
  errorBody,
  FakeApi,
  fakeToken,
  okData,
  toBookingViewDto,
} from '../../../tests/support/fake-api';
import { ApiAdminReader } from './api-admin-reader';
import { ApiBookingQueries } from './api-booking-queries';
import { ApiCatalogReader } from './api-catalog-reader';
import { ApiClient, ApiError, type TokenProvider } from './api-client';
import { ApiStudioReader } from './api-studio-reader';
import { BookingFolioIndex } from './booking-refs';

function clientFor(api: FakeApi, tokenProvider: TokenProvider = fakeToken('tok-1')) {
  return new ApiClient({ baseUrl: 'http://api.test', tokenProvider, fetch: api.fetch });
}

const adminId = '00000000-0000-4000-8000-0000000000f1' as UserId;

describe('ApiCatalogReader', () => {
  const card = {
    id: 'a1',
    slug: 'mariana-chef',
    type: 'chef',
    displayName: 'Mariana',
    headline: { es: 'h', en: 'h' },
    avatarPath: null,
    zones: [],
    cuisines: [],
    rating: null,
    priceRange: { from: 120000, to: 250000 },
  };

  it('search manda los filtros como consulta (precios en centavos) y sin token', async () => {
    const api = new FakeApi().on('GET /catalog/allies', okData([card]));
    const reader = new ApiCatalogReader(clientFor(api));

    const result = await reader.search({
      type: 'chef',
      zoneSlug: 'sayulita',
      guests: 6,
      date: '2027-02-01',
      minPricePerPerson: Money.pesos(1000),
      maxPricePerPerson: Money.pesos(2500),
      excludeAllyId: 'a9' as never,
      limit: 4,
      offset: 8,
    });

    const call = api.calls[0]!;
    expect(Object.fromEntries(call.query)).toEqual({
      type: 'chef',
      zoneSlug: 'sayulita',
      guests: '6',
      date: '2027-02-01',
      minPricePerPerson: '100000',
      maxPricePerPerson: '250000',
      excludeAllyId: 'a9',
      limit: '4',
      offset: '8',
    });
    expect(call.headers.has('Authorization')).toBe(false);
    expect(result[0]?.priceRange?.from).toEqual(Money.fromCents(120000));
  });

  it('search sin filtros no manda consulta', async () => {
    const api = new FakeApi().on('GET /catalog/allies', okData([]));
    expect(await new ApiCatalogReader(clientFor(api)).search({})).toEqual([]);
    expect([...api.calls[0]!.query]).toEqual([]);
  });

  it('getProfile pide /catalog/allies/{type}/{slug}; un 404 es null', async () => {
    const api = new FakeApi()
      .on(
        'GET /catalog/allies/chef/mariana-chef',
        okData({
          ...card,
          bio: { es: '', en: '' },
          experienceYears: 1,
          languages: [],
          galleryPaths: [],
          packages: [],
          reviews: [],
        }),
      )
      .on('GET /catalog/allies/chef/no-existe', errorBody(404, 'not_found'));
    const reader = new ApiCatalogReader(clientFor(api));
    expect((await reader.getProfile('chef', 'mariana-chef'))?.slug).toBe('mariana-chef');
    expect(await reader.getProfile('chef', 'no-existe')).toBeNull();
  });

  it('listPublicSlugs, listZones y listCuisines', async () => {
    const api = new FakeApi()
      .on(
        'GET /catalog/slugs',
        okData([{ type: 'chef', slug: 'a', updatedAt: '2027-01-02T10:00:00.000Z' }]),
      )
      .on('GET /catalog/zones', okData([{ id: 'z1', slug: 'sayulita', name: 'Sayulita' }]))
      .on(
        'GET /catalog/cuisines',
        okData([{ id: 'c1', slug: 'mexicana', name: { es: 'Mexicana', en: 'Mexican' } }]),
      );
    const reader = new ApiCatalogReader(clientFor(api));
    expect((await reader.listPublicSlugs())[0]?.updatedAt).toEqual(
      new Date('2027-01-02T10:00:00.000Z'),
    );
    expect(await reader.listZones()).toEqual([{ id: 'z1', slug: 'sayulita', name: 'Sayulita' }]);
    expect((await reader.listCuisines())[0]?.name.en).toBe('Mexican');
  });

  it('un error de la API al buscar se propaga (la página muestra su error, no un catálogo vacío)', async () => {
    const api = new FakeApi().on('GET /catalog/allies', errorBody(500, 'server_error'));
    await expect(new ApiCatalogReader(clientFor(api)).search({})).rejects.toBeInstanceOf(ApiError);
  });
});

describe('ApiBookingQueries', () => {
  const view = aBookingView();
  const folio = view.booking.props.folio;
  const detail = (hasReview: boolean) => okData({ view: toBookingViewDto(view), hasReview });

  function queriesFor(api: FakeApi, options: { token?: TokenProvider; now?: () => number } = {}) {
    const index = new BookingFolioIndex();
    const client = clientFor(api, options.token);
    return { index, queries: new ApiBookingQueries(client, index, options.now), client };
  }

  it('getViewByFolio devuelve la reserva reconstruida y recuerda su folio', async () => {
    const api = new FakeApi().on(`GET /bookings/${folio}`, detail(false));
    const { queries, index } = queriesFor(api);

    const result = await queries.getViewByFolio(folio);

    expect(result).toEqual(view);
    expect(index.recall(view.booking.id)).toBe(folio);
  });

  it('getViewByFolio de una reserva ajena o inexistente (404) es null', async () => {
    const api = new FakeApi().on('GET /bookings/CCMX-NOPE', errorBody(404, 'not_found'));
    expect(await queriesFor(api).queries.getViewByFolio('CCMX-NOPE')).toBeNull();
  });

  it('hasReview reutiliza lo que ya trajo getViewByFolio: una sola llamada a la API', async () => {
    const api = new FakeApi().on(`GET /bookings/${folio}`, detail(true));
    const { queries } = queriesFor(api);

    await queries.getViewByFolio(folio);
    expect(await queries.hasReview(view.booking.id)).toBe(true);
    expect(api.calls).toHaveLength(1);
  });

  it('hasReview no se comparte entre personas: con otro token vuelve a preguntar', async () => {
    let token = 'token-de-ana';
    const api = new FakeApi().on(`GET /bookings/${folio}`, (call) =>
      // La API responde distinto según quién pregunta.
      call.headers.get('Authorization') === 'Bearer token-de-ana' ? detail(true) : detail(false),
    );
    const { queries } = queriesFor(api, { token: async () => token });

    await queries.getViewByFolio(folio);
    expect(await queries.hasReview(view.booking.id)).toBe(true);

    token = 'token-de-luis';
    expect(await queries.hasReview(view.booking.id)).toBe(false);
    expect(api.calls).toHaveLength(2);
  });

  it('hasReview vuelve a preguntar cuando lo recordado ya venció', async () => {
    let now = 1_000_000;
    const api = new FakeApi().on(`GET /bookings/${folio}`, detail(false));
    const { queries } = queriesFor(api, { now: () => now });

    await queries.getViewByFolio(folio);
    now += 60_000;
    expect(await queries.hasReview(view.booking.id)).toBe(false);
    expect(api.calls).toHaveLength(2);
  });

  it('hasReview de una reserva que no conoce busca su folio en los listados de la persona', async () => {
    const api = new FakeApi()
      .on('GET /bookings', okData([toBookingViewDto(view)]))
      .on(`GET /bookings/${folio}`, detail(true));
    expect(await queriesFor(api).queries.hasReview(view.booking.id)).toBe(true);
  });

  it('hasReview de una reserva que la persona no ve es false', async () => {
    const api = new FakeApi()
      .on('GET /bookings', okData([]))
      .on('GET /admin/bookings', errorBody(403, 'forbidden'));
    expect(await queriesFor(api).queries.hasReview('desconocida')).toBe(false);
  });

  it('listForDiner y listForAllyUser son GET /bookings (la API decide por el token)', async () => {
    const api = new FakeApi().on('GET /bookings', okData([toBookingViewDto(view)]));
    const { queries } = queriesFor(api);
    expect(await queries.listForDiner('cualquiera')).toEqual([view]);
    expect(await queries.listForAllyUser('cualquiera')).toEqual([view]);
    expect(api.calls.every((c) => c.path === '/bookings' && [...c.query].length === 0)).toBe(true);
  });
});

describe('BookingFolioIndex', () => {
  it('acota lo que recuerda: las relaciones más viejas se olvidan', () => {
    const index = new BookingFolioIndex();
    for (let i = 0; i < 5_005; i++) index.remember(`id-${i}`, `F-${i}`);
    expect(index.recall('id-0')).toBeUndefined();
    expect(index.recall('id-5004')).toBe('F-5004');
  });
});

describe('ApiAdminReader', () => {
  const at = '2027-01-03T10:00:00.000Z';

  it('counts no manda nada del reloj ni de las reglas: la API usa los suyos', async () => {
    const counts = {
      pendingApplications: 1,
      pendingRefunds: 2,
      openClaims: 3,
      paymentAnomalies: 4,
      duePayoutBookings: 5,
    };
    const api = new FakeApi().on('GET /admin/counts', okData(counts));
    const reader = new ApiAdminReader(clientFor(api));
    expect(await reader.counts(new Date(), 48)).toEqual(counts);
    expect([...api.calls[0]!.query]).toEqual([]);
  });

  it('listApplications manda los estados separados por coma y reconstruye la fecha', async () => {
    const api = new FakeApi().on(
      'GET /admin/applications',
      okData([{ allyId: 'a1', status: 'pending', createdAt: at, documents: [] }]),
    );
    const result = await new ApiAdminReader(clientFor(api)).listApplications([
      'pending',
      'rejected',
    ]);
    expect(api.calls[0]?.query.get('status')).toBe('pending,rejected');
    expect(result[0]?.createdAt).toEqual(new Date(at));
  });

  it('listPendingRefunds y listPaymentAnomalies', async () => {
    const api = new FakeApi()
      .on(
        'GET /admin/refunds/pending',
        okData([{ id: 'r1', amount: 250000, allyCharge: 0, createdAt: at }]),
      )
      .on(
        'GET /admin/payments/anomalies',
        okData([{ paymentId: 'p', amount: 1, bookingTotal: 2, createdAt: at }]),
      );
    const reader = new ApiAdminReader(clientFor(api));
    expect((await reader.listPendingRefunds())[0]?.amount).toEqual(Money.fromCents(250000));
    expect((await reader.listPaymentAnomalies())[0]?.bookingTotal).toEqual(Money.fromCents(2));
  });

  it('listClaims manda su estado', async () => {
    const api = new FakeApi().on('GET /admin/claims', okData([{ id: 'c1', createdAt: at }]));
    const reader = new ApiAdminReader(clientFor(api));
    expect((await reader.listClaims('open'))[0]?.createdAt).toEqual(new Date(at));
    expect(api.callsTo('GET /admin/claims')[0]?.query.get('status')).toBe('open');
  });

  it('listDuePayouts es GET /admin/payouts/due y reconstruye los montos', async () => {
    const api = new FakeApi().on(
      'GET /admin/payouts/due',
      okData([
        {
          allyId: 'a1',
          allyName: 'M',
          clabe: null,
          gross: 410000,
          pendingCharges: 0,
          bookings: [{ bookingId: 'b', folio: 'F', endedAt: at, allyPayout: 410000 }],
        },
      ]),
    );
    const [group] = await new ApiAdminReader(clientFor(api)).listDuePayouts(new Date(), 48);
    expect(group?.gross).toEqual(Money.fromCents(410000));
    expect(group?.bookings[0]?.endedAt).toEqual(new Date(at));
  });

  it('una persona que no es administradora recibe el error de la API', async () => {
    const api = new FakeApi().on('GET /admin/counts', errorBody(403, 'forbidden'));
    await expect(new ApiAdminReader(clientFor(api)).counts(new Date(), 48)).rejects.toMatchObject({
      code: 'forbidden',
    });
  });
});

describe('ApiStudioReader', () => {
  const studio = {
    allyId: 'a1',
    userId: adminId,
    status: 'approved',
    publishedAt: '2027-01-02T10:00:00.000Z',
    guidelines: [],
    packages: [],
  };
  const readiness = { issues: ['bio_too_short'], invalidPackages: [], ready: false };

  it('getWithReadiness trae el panel y la lista de verificación que calcula la API', async () => {
    const api = new FakeApi().on('GET /ally/studio', okData({ studio, readiness }));
    const result = await new ApiStudioReader(clientFor(api)).getWithReadiness(adminId);
    expect(result?.view.publishedAt).toEqual(new Date('2027-01-02T10:00:00.000Z'));
    expect(result?.readiness).toEqual(readiness);
  });

  it('getByUserId es la misma llamada, sin la lista', async () => {
    const api = new FakeApi().on('GET /ally/studio', okData({ studio, readiness }));
    const view = await new ApiStudioReader(clientFor(api)).getByUserId(adminId);
    expect(view?.status).toBe('approved');
  });

  it('sin perfil de aliado (studio null o 404) es null', async () => {
    const empty = new FakeApi().on('GET /ally/studio', okData({ studio: null, readiness: null }));
    expect(await new ApiStudioReader(clientFor(empty)).getWithReadiness(adminId)).toBeNull();

    const missing = new FakeApi().on('GET /ally/studio', errorBody(404, 'not_found'));
    expect(await new ApiStudioReader(clientFor(missing)).getByUserId(adminId)).toBeNull();
  });
});
