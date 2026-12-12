import { describe, expect, it } from 'vitest';
import { errorBody, FakeApi, fakeToken, okData } from '../../../../tests/support/fake-api';
import { ApiClient } from '../api-client';
import { ApiSeoGateway } from './api-seo-gateway';

function gatewayFor(
  api: FakeApi,
  options: { internalKey?: string | null; now?: () => number } = {},
) {
  return new ApiSeoGateway(
    new ApiClient({
      baseUrl: 'http://api.test',
      tokenProvider: fakeToken('tok-1'),
      fetch: api.fetch,
    }),
    {
      baseUrl: 'http://api.test',
      internalKey: options.internalKey === undefined ? 'clave-de-servicio' : options.internalKey,
      fetch: api.fetch,
      ...(options.now ? { now: options.now } : {}),
    },
  );
}

const resolved = {
  title: 'Chefs privados en Sayulita · ChefConnectMX',
  description: 'Reserva chefs privados en Sayulita.',
  canonical: 'https://chefconnectmx.com/es/zones/sayulita',
  robots: {
    index: true,
    follow: true,
    advanced: {
      noarchive: false,
      nosnippet: false,
      noimageindex: false,
      maxSnippet: null,
      maxImagePreview: null,
      maxVideoPreview: null,
    },
    content: 'index, follow',
  },
  openGraph: {
    title: 'Chefs privados en Sayulita',
    description: 'Reserva…',
    type: 'website',
    url: 'https://chefconnectmx.com/es/zones/sayulita',
    locale: 'es_MX',
    siteName: 'ChefConnectMX',
    image: null,
  },
  twitter: { card: 'summary_large_image', title: 't', description: 'd', image: null },
  alternates: [
    { locale: 'es', path: '/zones/sayulita', url: 'https://chefconnectmx.com/es/zones/sayulita' },
  ],
  schema: { type: 'CollectionPage', overrides: {} },
  breadcrumbTitle: null,
  focusKeyphrase: null,
  cornerstone: false,
  sitemapInclude: true,
};

const metaJson = {
  entityType: 'zone',
  entityId: 'z1',
  locale: 'es',
  exists: true,
  seoTitle: 'Chefs en %%zone%%',
  metaDescription: null,
  focusKeyphrase: 'chef privado sayulita',
  relatedKeyphrases: [],
  canonicalUrl: null,
  robotsIndex: true,
  robotsFollow: true,
  robotsAdvanced: resolved.robots.advanced,
  ogTitle: null,
  ogDescription: null,
  ogImageMediaId: null,
  twitterCard: 'summary_large_image',
  schemaType: null,
  schemaOverrides: {},
  breadcrumbTitle: null,
  cornerstone: false,
  sitemapInclude: true,
  scoreSeo: 80,
  scoreReadability: null,
  analysisSnapshot: null,
  analyzedAt: '2027-01-10T18:00:00.000Z',
  updatedBy: 'u1',
  updatedAt: '2027-01-10T18:00:00.000Z',
};

describe('ApiSeoGateway · público', () => {
  it('resolveEntity pide /seo/resolve sin sesión y con etiquetas de caché', async () => {
    const api = new FakeApi().on('GET /seo/resolve', okData(resolved));
    const seo = await gatewayFor(api).resolveEntity({
      entityType: 'occasion',
      slug: 'christmas',
      locale: 'es',
    });
    expect(seo?.title).toBe(resolved.title);
    const call = api.callsTo('GET /seo/resolve')[0]!;
    expect(call.query.get('entityType')).toBe('occasion');
    expect(call.query.get('slug')).toBe('christmas');
    expect(call.query.get('locale')).toBe('es');
    expect(call.query.has('allyType')).toBe(false);
    expect(call.headers.get('Authorization')).toBeNull();
  });

  it('resolveEntity devuelve null ante 404', async () => {
    const api = new FakeApi().on('GET /seo/resolve', errorBody(404, 'not_found'));
    expect(
      await gatewayFor(api).resolveEntity({ entityType: 'zone', slug: 'nada', locale: 'en' }),
    ).toBeNull();
  });

  it('publicSettings junta las lecturas de una ráfaga (10 s) y reconstruye las imágenes', async () => {
    let now = 0;
    const api = new FakeApi().on(
      'GET /seo/settings',
      okData({
        siteName: 'ChefConnectMX',
        separator: '|',
        defaultOgImage: {
          id: 'm1',
          path: 'cms/2027/01/og.jpg',
          mime: 'image/jpeg',
          width: 1200,
          height: 630,
          alt: 'Logo',
          variants: [{ width: 640, height: 336, format: 'webp', path: 'cms/a.webp', sizeBytes: 1 }],
        },
        organization: {
          name: 'ChefConnectMX',
          legalName: '',
          url: '',
          logoMediaId: null,
          sameAs: ['https://instagram.com/chefconnectmx'],
          email: '',
          phone: '',
          logo: null,
        },
        robotsTxt: 'Disallow: /tmp/',
        llmsTxt: '',
        verification: { google: 'abc', bing: '' },
      }),
    );
    const gateway = gatewayFor(api, { now: () => now });
    const settings = await gateway.publicSettings();
    expect(settings.separator).toBe('|');
    expect(settings.defaultOgImage?.variants[0]?.width).toBe(640);
    expect(settings.organization.sameAs).toEqual(['https://instagram.com/chefconnectmx']);
    expect(settings.verification['google']).toBe('abc');
    now += 5_000;
    await gateway.publicSettings();
    expect(api.callsTo('GET /seo/settings')).toHaveLength(1);
    now += 6_000;
    await gateway.publicSettings();
    expect(api.callsTo('GET /seo/settings')).toHaveLength(2);
  });

  it('publicSettings no conserva un fallo', async () => {
    let fail = true;
    const api = new FakeApi().on('GET /seo/settings', () =>
      fail ? errorBody(500, 'server_error') : okData({ siteName: 'X', separator: '·' }),
    );
    const gateway = gatewayFor(api);
    await expect(gateway.publicSettings()).rejects.toThrow();
    fail = false;
    expect((await gateway.publicSettings()).siteName).toBe('X');
  });

  it('sitemapPages lee el índice de páginas con fechas', async () => {
    const api = new FakeApi().on(
      'GET /cms/pages/index',
      okData([
        {
          path: '/nosotros',
          locale: 'es',
          alternates: [
            { locale: 'es', path: '/nosotros' },
            { locale: 'en', path: '/about' },
          ],
          updatedAt: '2027-01-10T18:00:00.000Z',
        },
      ]),
    );
    const pages = await gatewayFor(api).sitemapPages();
    expect(pages[0]?.updatedAt).toEqual(new Date('2027-01-10T18:00:00.000Z'));
    expect(pages[0]?.alternates).toHaveLength(2);
  });

  it('entityIndex lee el índice de entidades sin sesión, con fechas y lo marcado fuera del sitemap', async () => {
    const api = new FakeApi().on(
      'GET /seo/index',
      okData({
        items: [
          {
            entityType: 'ally',
            entityId: 'a-1',
            slug: 'diego-salazar',
            allyType: 'mixologist',
            paths: { es: '/mixologo/diego-salazar', en: '/mixologist/diego-salazar' },
            sitemap: { es: true, en: false },
            updatedAt: '2027-01-10T18:00:00.000Z',
          },
          {
            entityType: 'occasion',
            entityId: 'christmas',
            slug: 'christmas',
            allyType: null,
            paths: { es: '/occasions/christmas', en: '/occasions/christmas' },
            sitemap: { es: true, en: true },
            updatedAt: null,
          },
        ],
      }),
    );
    const index = await gatewayFor(api).entityIndex();
    expect(index[0]).toEqual({
      entityType: 'ally',
      entityId: 'a-1',
      slug: 'diego-salazar',
      allyType: 'mixologist',
      paths: { es: '/mixologo/diego-salazar', en: '/mixologist/diego-salazar' },
      sitemap: { es: true, en: false },
      updatedAt: new Date('2027-01-10T18:00:00.000Z'),
    });
    expect(index[1]?.allyType).toBeNull();
    expect(index[1]?.updatedAt).toBeNull();
    expect(api.callsTo('GET /seo/index')[0]!.headers.get('Authorization')).toBeNull();
  });

  it('reportNotFound envía la clave de servicio y nunca lanza', async () => {
    const api = new FakeApi().on('POST /cms/not-found', new Response(null, { status: 204 }));
    await gatewayFor(api).reportNotFound({
      path: '/es/nosotros-viejo',
      locale: 'es',
      referrer: 'https://google.com/search?q=x',
    });
    const call = api.callsTo('POST /cms/not-found')[0]!;
    expect(call.headers.get('X-Internal-Key')).toBe('clave-de-servicio');
    expect(call.json).toEqual({
      path: '/es/nosotros-viejo',
      locale: 'es',
      referrer: 'https://google.com/search?q=x',
    });

    const down = new FakeApi(); // sin ruta: el fetch falla
    await expect(
      gatewayFor(down).reportNotFound({ path: '/x', locale: null, referrer: null }),
    ).resolves.toBeUndefined();
  });

  it('sin clave de servicio no reporta 404', async () => {
    const api = new FakeApi();
    await gatewayFor(api, { internalKey: null }).reportNotFound({
      path: '/x',
      locale: null,
      referrer: null,
    });
    expect(api.calls).toHaveLength(0);
  });
});

describe('ApiSeoGateway · panel', () => {
  it('getMeta y saveMeta usan la sesión y reconstruyen fechas', async () => {
    const api = new FakeApi()
      .on('GET /admin/seo/meta/zone/z1', okData(metaJson))
      .on('PUT /admin/seo/meta/zone/z1', okData({ ...metaJson, seoTitle: null }));
    const gateway = gatewayFor(api);
    const meta = await gateway.getMeta('zone', 'z1', 'es');
    expect(meta?.analyzedAt).toEqual(new Date('2027-01-10T18:00:00.000Z'));
    const saved = await gateway.saveMeta('zone', 'z1', 'es', { seoTitle: null, scoreSeo: 90 });
    expect(saved.ok && saved.value.seoTitle).toBeNull();
    const put = api.callsTo('PUT /admin/seo/meta/zone/z1')[0]!;
    expect(put.query.get('locale')).toBe('es');
    expect(put.json).toEqual({ seoTitle: null, scoreSeo: 90 });
    expect(put.headers.get('Authorization')).toBe('Bearer tok-1');
  });

  it('saveMeta devuelve el error de validación con su motivo', async () => {
    const api = new FakeApi().on(
      'PUT /admin/seo/meta/zone/z1',
      errorBody(422, 'validation_failed', 'Canonical no válido', {
        reason: 'invalid_canonical',
        fields: { canonicalUrl: 'x' },
      }),
    );
    const result = await gatewayFor(api).saveMeta('zone', 'z1', 'es', { canonicalUrl: 'http://x' });
    expect(result.ok).toBe(false);
    expect(!result.ok && result.error.details['reason']).toBe('invalid_canonical');
  });

  it('keyphraseUsage excluye la entidad propia', async () => {
    const api = new FakeApi().on(
      'GET /admin/seo/keyphrase/check',
      okData({ usedBy: [{ entityType: 'page', entityId: 'p2', label: 'Otra' }] }),
    );
    const usage = await gatewayFor(api).keyphraseUsage('chef privado', 'es', {
      entityType: 'page',
      entityId: 'p1',
    });
    expect(usage).toHaveLength(1);
    const call = api.callsTo('GET /admin/seo/keyphrase/check')[0]!;
    expect(call.query.get('excludeEntityType')).toBe('page');
    expect(call.query.get('excludeEntityId')).toBe('p1');
  });

  it('templates: un editor recibe forbidden como resultado (no lanza)', async () => {
    const api = new FakeApi().on('GET /admin/seo/templates', errorBody(403, 'forbidden'));
    const result = await gatewayFor(api).templates();
    expect(!result.ok && result.error.code).toBe('forbidden');
  });

  it('saveTemplates envía la lista', async () => {
    const api = new FakeApi().on(
      'PUT /admin/seo/templates',
      okData([
        {
          entityType: 'zone',
          locale: 'es',
          titleTpl: 'x',
          descriptionTpl: null,
          ogTitleTpl: null,
          ogDescriptionTpl: null,
          robotsDefault: { index: true, follow: true },
          schemaType: 'CollectionPage',
          isDefault: false,
          updatedAt: '2027-01-10T18:00:00.000Z',
        },
      ]),
    );
    const result = await gatewayFor(api).saveTemplates([
      { entityType: 'zone', locale: 'es', titleTpl: 'x' },
    ]);
    expect(result.ok && result.value[0]?.updatedAt).toEqual(new Date('2027-01-10T18:00:00.000Z'));
    expect(api.callsTo('PUT /admin/seo/templates')[0]!.json).toEqual({
      templates: [{ entityType: 'zone', locale: 'es', titleTpl: 'x' }],
    });
  });

  it('saveSettings invalida la caché de los ajustes públicos', async () => {
    const api = new FakeApi()
      .on('GET /seo/settings', okData({ siteName: 'A', separator: '·' }))
      .on('PUT /admin/seo/settings', okData({ siteName: 'B' }));
    const gateway = gatewayFor(api);
    await gateway.publicSettings();
    await gateway.saveSettings({ siteName: 'B' });
    await gateway.publicSettings();
    expect(api.callsTo('GET /seo/settings')).toHaveLength(2);
  });

  it('listRedirects arma la consulta y reconstruye fechas', async () => {
    const api = new FakeApi().on(
      'GET /admin/redirects',
      okData({
        items: [
          {
            id: 'r1',
            source: '/es/nosotros-viejo',
            matchType: 'exact',
            target: '/es/how-it-works',
            statusCode: 301,
            preserveQuery: true,
            isActive: true,
            origin: 'manual',
            locale: 'es',
            hits: 0,
            lastHitAt: null,
            note: null,
            createdBy: 'u1',
            createdAt: '2027-01-10T18:00:00.000Z',
            updatedAt: '2027-01-10T18:00:00.000Z',
          },
        ],
        total: 1,
      }),
    );
    const page = await gatewayFor(api).listRedirects({
      q: ' viejo ',
      active: false,
      origin: 'manual',
      page: 2,
      perPage: 25,
    });
    expect(page.total).toBe(1);
    expect(page.items[0]?.createdAt).toBeInstanceOf(Date);
    const query = api.callsTo('GET /admin/redirects')[0]!.query;
    expect(query.get('q')).toBe('viejo');
    expect(query.get('active')).toBe('0');
    expect(query.get('origin')).toBe('manual');
    expect(query.get('page')).toBe('2');
  });

  it('createRedirect devuelve el bucle como error de validación', async () => {
    const api = new FakeApi().on(
      'POST /admin/redirects',
      errorBody(422, 'validation_failed', 'Bucle', {
        reason: 'redirect_loop',
        fields: { target: 'x' },
      }),
    );
    const result = await gatewayFor(api).createRedirect({ source: '/a', target: '/a' });
    expect(!result.ok && result.error.details['reason']).toBe('redirect_loop');
  });

  it('importRedirects sube el archivo como multipart', async () => {
    const api = new FakeApi().on(
      'POST /admin/redirects/import',
      okData({ created: 2, skipped: 1, errors: [{ line: 4, message: 'Código no válido' }] }),
    );
    const result = await gatewayFor(api).importRedirects({
      fileName: 'r.csv',
      contentType: 'text/csv',
      data: new TextEncoder().encode('/a,/b,301'),
    });
    expect(result.ok && result.value.created).toBe(2);
    expect(api.callsTo('POST /admin/redirects/import')[0]!.form?.get('file')).toBeInstanceOf(Blob);
  });

  it('testRedirect, 404 y actualizaciones', async () => {
    const api = new FakeApi()
      .on(
        'POST /admin/redirects/test',
        okData({ chain: [{ from: '/es/a', to: '/es/b', status: 301 }], loop: false }),
      )
      .on(
        'GET /admin/seo/not-found',
        okData({
          items: [
            {
              id: 7,
              path: '/es/x',
              locale: 'es',
              referrerHost: null,
              hits: 3,
              firstSeenAt: '2027-01-10T18:00:00.000Z',
              lastSeenAt: '2027-01-11T18:00:00.000Z',
              status: 'open',
              redirectId: null,
            },
          ],
          total: 1,
        }),
      )
      .on('PATCH /admin/seo/not-found/n1', okData(null))
      .on('POST /admin/seo/not-found/n1/redirect', okData({ redirectId: 'r9' }, 201))
      .on('PATCH /admin/redirects/r1', okData(null))
      .on('DELETE /admin/redirects/r1', okData(null));
    const gateway = gatewayFor(api);
    const trace = await gateway.testRedirect('/a', 'es');
    expect(trace.ok && trace.value.chain).toHaveLength(1);
    expect(api.callsTo('POST /admin/redirects/test')[0]!.json).toEqual({
      path: '/a',
      locale: 'es',
    });
    const notFound = await gateway.listNotFound({
      sort: '-hits',
      status: 'open',
      page: 1,
      perPage: 25,
    });
    expect(notFound.items[0]?.lastSeenAt).toEqual(new Date('2027-01-11T18:00:00.000Z'));
    expect(notFound.items[0]?.id).toBe('7'); // la API usa ids numéricos en los 404
    expect(api.callsTo('GET /admin/seo/not-found')[0]!.query.get('sort')).toBe('-hits');
    expect((await gateway.setNotFoundStatus('n1', 'ignored')).ok).toBe(true);
    const redirected = await gateway.redirectNotFound('n1', '/es', 302);
    expect(redirected.ok && redirected.value.redirectId).toBe('r9');
    expect((await gateway.updateRedirect('r1', { isActive: false })).ok).toBe(true);
    expect(api.callsTo('PATCH /admin/redirects/r1')[0]!.json).toEqual({ isActive: false });
    expect((await gateway.deleteRedirect('r1')).ok).toBe(true);
  });

  it('pageContext y mediaInfo (derivado ≥ 1200 px)', async () => {
    const api = new FakeApi()
      .on(
        'GET /admin/cms/pages/p1',
        okData({
          page: {
            id: 'p1',
            locale: 'es',
            title: 'Nosotros',
            path: '/nosotros',
            publicPath: '/es/nosotros',
            status: 'published',
          },
          translations: [
            { pageId: 'p2', locale: 'en', path: '/about', status: 'draft', title: 'About' },
          ],
        }),
      )
      .on(
        'GET /admin/media/m1',
        okData({
          id: 'm1',
          path: 'cms/o.jpg',
          mime: 'image/jpeg',
          width: 3000,
          height: 2000,
          sizeBytes: 900000,
          variants: [
            { width: 1024, path: 'cms/1024.webp' },
            { width: 2400, path: 'cms/2400.webp' },
            { width: 1600, path: 'cms/1600.webp' },
          ],
        }),
      );
    const gateway = gatewayFor(api);
    const page = await gateway.pageContext('p1');
    expect(page?.publicPath).toBe('/es/nosotros');
    expect(page?.translations[0]?.locale).toBe('en');
    expect((await gateway.mediaInfo('m1'))?.path).toBe('cms/1600.webp');
  });
});
