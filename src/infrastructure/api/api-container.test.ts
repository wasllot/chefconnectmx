import { afterEach, describe, expect, it, vi } from 'vitest';
import { loadConfig } from '@/config/env';
import { DEFAULT_BUSINESS_RULES } from '@/domain/rules/business-rules';
import {
  aBookingView,
  errorBody,
  FakeApi,
  fakeToken,
  okData,
  toBookingViewDto,
} from '../../../tests/support/fake-api';
import type { CookieJar } from '../auth/cookie-jar';
import { createApiContainer } from './api-container';
import { SESSION_COOKIE } from './api-identity-provider';

const META = {
  rules: { ...DEFAULT_BUSINESS_RULES, commissionBps: 1500, minLeadTimeHours: 72 },
  termsVersion: 'terms-api',
  privacyVersion: 'privacy-api',
  supportEmail: 'soporte@api.test',
  whatsappNumber: '523221234567',
  mediaBaseUrl: 'http://media.test/storage/ally-media/',
};

const configFor = (env: Record<string, string> = {}) =>
  loadConfig({ API_URL: 'http://api.test', ...env });

function containerFor(
  api: FakeApi,
  options: { env?: Record<string, string>; now?: () => number } = {},
) {
  return createApiContainer(configFor(options.env), {
    tokenProvider: fakeToken('tok-1'),
    fetch: api.fetch,
    ...(options.now ? { now: options.now } : {}),
  });
}

afterEach(() => {
  delete (globalThis as { __chefconnectMediaBase?: string }).__chefconnectMediaBase;
});

describe('contenedor HTTP', () => {
  it('arma el AppContainer con las reglas y los textos de GET /meta', async () => {
    const api = new FakeApi().on('GET /meta', okData(META));
    const container = await containerFor(api).get();

    expect(container.rules.commissionBps).toBe(1500);
    expect(container.rules.minLeadTimeHours).toBe(72);
    // Lo que la API no manda se completa con los valores por defecto.
    expect(container.rules.cancellation).toEqual(DEFAULT_BUSINESS_RULES.cancellation);
    expect(container.config.env.TERMS_VERSION).toBe('terms-api');
    expect(container.config.env.PRIVACY_VERSION).toBe('privacy-api');
    expect(container.config.env.SUPPORT_EMAIL).toBe('soporte@api.test');
    expect(container.config.env.WHATSAPP_NUMBER).toBe('523221234567');
    expect(container.config.apiUrl).toBe('http://api.test');
    expect(container.mediaBaseUrl).toBe('http://media.test/storage/ally-media');
    // /meta es público: no lleva token.
    expect(api.calls[0]?.headers.has('Authorization')).toBe(false);
  });

  it('expone los casos de uso de la web, no los que ejecuta Laravel (webhook de pago y tareas programadas)', async () => {
    const container = await containerFor(new FakeApi().on('GET /meta', okData(META))).get();
    expect(container.downloads).not.toBeNull();
    expect(container).toHaveProperty('useCases.submitBookingRequest.execute');
    expect(container.useCases).not.toHaveProperty('processPaymentWebhook');
  });

  it('anota la base de las fotos para mediaUrl', async () => {
    const { mediaUrl } = await import('@/web/site');
    const api = new FakeApi().on('GET /meta', okData(META));
    await containerFor(api).get();
    vi.stubEnv('API_URL', 'http://api.test');
    expect(mediaUrl('demo/mariana/foto.jpg')).toBe(
      'http://media.test/storage/ally-media/demo/mariana/foto.jpg',
    );
    expect(mediaUrl(null)).toBeNull();
    vi.unstubAllEnvs();
  });

  it('guarda /meta en memoria: no se vuelve a pedir hasta que vence (5 min)', async () => {
    let now = 0;
    const api = new FakeApi().on('GET /meta', okData(META));
    const handle = containerFor(api, { now: () => now });

    const first = await handle.get();
    const second = await handle.get();
    expect(second).toBe(first); // mismo contenedor mientras /meta no cambia
    now = 4 * 60_000;
    await handle.get();
    expect(api.callsTo('GET /meta')).toHaveLength(1);

    now = 5 * 60_000 + 1;
    await handle.get();
    expect(api.callsTo('GET /meta')).toHaveLength(2);
  });

  it('varias lecturas simultáneas comparten una sola llamada a /meta', async () => {
    const api = new FakeApi().on('GET /meta', okData(META));
    const handle = containerFor(api);
    await Promise.all([handle.get(), handle.get(), handle.get()]);
    expect(api.callsTo('GET /meta')).toHaveLength(1);
  });

  it('si /meta falla al refrescar conserva lo anterior (no rompe la página)', async () => {
    let now = 0;
    let failing = false;
    const api = new FakeApi().on('GET /meta', () =>
      failing ? errorBody(500, 'server_error') : okData(META),
    );
    const handle = containerFor(api, { now: () => now });
    await handle.get();

    failing = true;
    now = 6 * 60_000;
    const stale = await handle.get();
    expect(stale.rules.commissionBps).toBe(1500);
    // Y no martilla a la API: espera unos segundos antes de reintentar.
    now += 5_000;
    await handle.get();
    expect(api.callsTo('GET /meta')).toHaveLength(2);
  });

  it('fuera de producción, si /meta falla desde el inicio, usa las reglas por defecto', async () => {
    const api = new FakeApi().on('GET /meta', errorBody(500, 'server_error'));
    const container = await containerFor(api, { env: { NODE_ENV: 'development' } }).get();
    expect(container.rules).toEqual(DEFAULT_BUSINESS_RULES);
    expect(container.mediaBaseUrl).toBe('http://api.test/storage/ally-media');
  });

  it('en producción, si /meta falla desde el inicio, el error se propaga (no se inventan reglas)', async () => {
    const api = new FakeApi().on('GET /meta', errorBody(500, 'server_error'));
    const handle = containerFor(api, {
      env: {
        NODE_ENV: 'production',
        APP_URL: 'https://app.test',
        API_URL: 'https://api.test',
        REVALIDATE_SECRET: 'secreto-de-revalidacion',
        INTERNAL_API_KEY: 'clave-de-servicio',
      },
    });
    await expect(handle.get()).rejects.toMatchObject({ kind: 'server' });
  });

  it('checkDatabase consulta GET /health y lanza si la API no está sana', async () => {
    const healthy = new FakeApi()
      .on('GET /meta', okData(META))
      .on('GET /health', okData({ status: 'ok' }));
    await expect((await containerFor(healthy).get()).checkDatabase()).resolves.toBeUndefined();

    const degraded = new FakeApi()
      .on('GET /meta', okData(META))
      .on('GET /health', okData({ status: 'degraded' }));
    await expect((await containerFor(degraded).get()).checkDatabase()).rejects.toThrow(/sana/);

    const down = new FakeApi()
      .on('GET /meta', okData(META))
      .on('GET /health', errorBody(503, 'unavailable'));
    await expect((await containerFor(down).get()).checkDatabase()).rejects.toMatchObject({
      status: 503,
    });
  });

  it('identityFor entrega un proveedor ligado a las cookies de la petición', async () => {
    const api = new FakeApi().on('GET /meta', okData(META)).on(
      'GET /auth/me',
      okData({
        id: 'u1',
        role: 'diner',
        fullName: 'C',
        email: 'c@x.y',
        phone: '1',
        locale: 'es',
      }),
    );
    const container = await containerFor(api).get();
    const jar: CookieJar = {
      getAll: () => [],
      get: (name) => (name === SESSION_COOKIE ? 'tok-cookie' : undefined),
      set: () => undefined,
      delete: () => undefined,
    };
    expect((await container.identityFor(jar).currentUser())?.id).toBe('u1');
    expect(api.callsTo('GET /auth/me')[0]?.headers.get('Authorization')).toBe('Bearer tok-cookie');
  });

  it('las herramientas de desarrollo solo existen fuera de producción', async () => {
    const api = new FakeApi().on('GET /meta', okData(META));
    expect((await containerFor(api).get()).dev).not.toBeNull();
    const production = containerFor(api, {
      env: {
        NODE_ENV: 'production',
        APP_URL: 'https://app.test',
        API_URL: 'https://api.test',
        REVALIDATE_SECRET: 'secreto-de-revalidacion',
        INTERNAL_API_KEY: 'clave-de-servicio',
      },
    });
    expect((await production.get()).dev).toBeNull();
  });

  it('sin API_URL la configuración ni siquiera carga', () => {
    expect(() => loadConfig({})).toThrow(/API_URL/);
  });
});

describe('herramientas de desarrollo sobre /dev/*', () => {
  const view = aBookingView();
  const folio = view.booking.props.folio;

  async function devWith(api: FakeApi) {
    api.on('GET /meta', okData(META));
    const { dev } = await containerFor(api).get();
    if (!dev) throw new Error('debía haber herramientas de desarrollo');
    return dev;
  }

  it('getCheckout lee GET /dev/checkout/{folio}: título del paquete en el idioma del comensal y total', async () => {
    const api = new FakeApi().on(`GET /dev/checkout/${folio}`, okData(toBookingViewDto(view)));
    const checkout = await (await devWith(api)).getCheckout(folio);
    expect(checkout?.title).toBe('Menú VIP');
    expect(checkout?.total.cents).toBe(view.booking.props.total.cents);
    expect(checkout?.view).toEqual(view);
  });

  it('getCheckout de un folio sin cobro (o con las herramientas apagadas, 404) es null', async () => {
    const api = new FakeApi().on('GET /dev/checkout/NOPE', errorBody(404, 'not_found'));
    expect(await (await devWith(api)).getCheckout('NOPE')).toBeNull();
  });

  it('simulatePayment manda el resultado a POST /dev/checkout/{folio}/pay', async () => {
    const api = new FakeApi().on(`POST /dev/checkout/${folio}/pay`, okData(null));
    const dev = await devWith(api);
    await dev.simulatePayment(folio, 'approved');
    await dev.simulatePayment(folio, 'rejected');
    expect(api.callsTo(`POST /dev/checkout/${folio}/pay`).map((c) => c.json)).toEqual([
      { outcome: 'approved' },
      { outcome: 'rejected' },
    ]);
  });

  it('simulatePayment lanza si la API rechaza el pago simulado', async () => {
    const api = new FakeApi().on(`POST /dev/checkout/${folio}/pay`, errorBody(404, 'not_found'));
    await expect((await devWith(api)).simulatePayment(folio, 'approved')).rejects.toMatchObject({
      code: 'not_found',
    });
  });

  it('listOutbox devuelve los correos con el más reciente primero; sin herramientas (404) es null', async () => {
    const message = (id: number, createdAt: string) => ({
      id,
      to: 'a@b.c',
      subject: `Asunto ${id}`,
      text: 't',
      html: '<p>t</p>',
      createdAt,
    });
    const api = new FakeApi().on(
      'GET /dev/outbox',
      okData([message(1, '2027-01-01T10:00:00.000Z'), message(2, '2027-01-01T12:00:00.000Z')]),
    );
    const outbox = await (await devWith(api)).listOutbox();
    expect(outbox?.map((m) => m.subject)).toEqual(['Asunto 2', 'Asunto 1']);
    expect(outbox?.[0]?.createdAt).toBeInstanceOf(Date);

    const off = new FakeApi().on('GET /dev/outbox', errorBody(404, 'not_found'));
    expect(await (await devWith(off)).listOutbox()).toBeNull();
  });
});

describe('proxy de descargas', () => {
  it('adminDocument y payoutsExport piden el archivo con el token y devuelven la respuesta cruda', async () => {
    const api = new FakeApi()
      .on('GET /meta', okData(META))
      .on(
        'GET /admin/documents/doc-1',
        () =>
          new Response('%PDF-1.4', {
            headers: {
              'Content-Type': 'application/pdf',
              'Content-Disposition': 'inline; filename="ine.pdf"',
            },
          }),
      )
      .on(
        'GET /admin/payouts/export',
        () =>
          new Response('folio,monto', {
            headers: { 'Content-Type': 'text/csv; charset=utf-8' },
          }),
      );
    const { downloads } = await containerFor(api).get();

    const document = await downloads!.adminDocument('doc-1');
    expect(document.headers.get('Content-Disposition')).toContain('ine.pdf');
    expect(await document.text()).toBe('%PDF-1.4');
    expect(api.callsTo('GET /admin/documents/doc-1')[0]?.headers.get('Authorization')).toBe(
      'Bearer tok-1',
    );

    const csv = await downloads!.payoutsExport('due');
    expect(csv.headers.get('Content-Type')).toContain('text/csv');
    expect(api.callsTo('GET /admin/payouts/export')[0]?.query.get('kind')).toBe('due');
  });

  it('un documento inexistente llega como 404 crudo (la ruta de Next decide qué mostrar)', async () => {
    const api = new FakeApi()
      .on('GET /meta', okData(META))
      .on('GET /admin/documents/nope', errorBody(404, 'not_found'));
    const { downloads } = await containerFor(api).get();
    expect((await downloads!.adminDocument('nope')).status).toBe(404);
  });
});
