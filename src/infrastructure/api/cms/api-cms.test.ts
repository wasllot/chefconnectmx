import { describe, expect, it } from 'vitest';
import { errorBody, FakeApi, fakeToken, okData } from '../../../../tests/support/fake-api';
import { ApiClient, ApiError } from '../api-client';
import { ApiCmsGateway } from './api-cms';

/** `fetch` falso que además anota las opciones de caché (`cache` / `next`) de cada llamada. */
function gatewayFor(api: FakeApi) {
  const inits: RequestInit[] = [];
  const fetchSpy: typeof fetch = (input, init) => {
    inits.push(init ?? {});
    return api.fetch(input, init);
  };
  const gateway = new ApiCmsGateway(
    new ApiClient({
      baseUrl: 'http://api.test',
      tokenProvider: fakeToken('tok-1'),
      fetch: fetchSpy,
    }),
  );
  return { gateway, inits };
}

const resolved = {
  id: 'p1',
  locale: 'es',
  path: '/nosotros',
  template: 'default',
  title: 'Nosotros',
  status: 'published',
  versionNo: 3,
  content: {
    schema: 1,
    puck: { root: { props: {} }, content: [], zones: {} },
    editor: { puck: '0.24.2' },
  },
  seo: { title: 'Nosotros · ChefConnectMX' },
  alternates: [{ locale: 'es', path: '/nosotros' }],
  breadcrumbs: [],
  media: {},
  publishedAt: '2027-01-10T18:00:00.000Z',
  updatedAt: '2027-01-10T18:00:00.000Z',
};

describe('ApiCmsGateway · público', () => {
  it('resolve pide sin credenciales y sin la caché de fetch (la capa web guarda la resolución)', async () => {
    const api = new FakeApi().on('GET /cms/pages/resolve', okData({ page: resolved }));
    const { gateway, inits } = gatewayFor(api);

    const result = await gateway.resolvePage('es', '/nosotros');

    expect(result).toEqual({ kind: 'page', page: resolved });
    const call = api.calls[0]!;
    expect(call.query.get('locale')).toBe('es');
    expect(call.query.get('path')).toBe('/nosotros');
    expect(call.headers.get('Authorization')).toBeNull();
    expect(inits[0]).toMatchObject({ cache: 'no-store' });
    expect(inits[0]!.next).toBeUndefined();
  });

  it('los textos de los medios llegan por idioma y quedan en el de la página', async () => {
    const ref = {
      id: 'm1',
      path: 'cms/m1.jpg',
      mime: 'image/jpeg',
      width: 10,
      height: 10,
      alt: { es: '', en: 'Chef plating' },
      caption: { es: 'Pie', en: 'Caption' },
      focalX: 50,
      focalY: 50,
      dominantColor: null,
      variants: [],
    };
    const api = new FakeApi().on(
      'GET /cms/pages/resolve',
      okData({ page: { ...resolved, media: { m1: ref } } }),
    );

    const result = await gatewayFor(api).gateway.resolvePage('es', '/nosotros');

    expect(result.kind === 'page' && result.page.media['m1']).toMatchObject({
      alt: 'Chef plating',
      caption: 'Pie',
    });
  });

  it('resolve traduce la redirección y el 404', async () => {
    const api = new FakeApi().on('GET /cms/pages/resolve', (call) =>
      call.query.get('path') === '/viejo'
        ? okData({ redirect: { to: '/es/nuevo', status: 301 } })
        : errorBody(404, 'not_found'),
    );
    const { gateway } = gatewayFor(api);

    expect(await gateway.resolvePage('es', '/viejo')).toEqual({
      kind: 'redirect',
      to: '/es/nuevo',
      status: 301,
    });
    expect(await gateway.resolvePage('es', '/nada')).toEqual({ kind: 'not_found' });
  });

  it('resolve lanza ante una respuesta fuera de contrato o un fallo del servidor', async () => {
    const broken = new FakeApi().on('GET /cms/pages/resolve', okData({ algo: 1 }));
    await expect(gatewayFor(broken).gateway.resolvePage('es', '/x')).rejects.toBeInstanceOf(
      ApiError,
    );

    const down = new FakeApi().on(
      'GET /cms/pages/resolve',
      () => new Response('boom', { status: 500 }),
    );
    await expect(gatewayFor(down).gateway.resolvePage('es', '/x')).rejects.toBeInstanceOf(ApiError);
  });

  it('la vista previa nunca se cachea y un token inválido es null', async () => {
    const api = new FakeApi().on('GET /cms/pages/preview', (call) =>
      call.query.get('token') === 'bueno'
        ? okData({ page: resolved })
        : errorBody(403, 'forbidden'),
    );
    const { gateway, inits } = gatewayFor(api);

    expect(await gateway.previewPage('bueno')).toEqual(resolved);
    expect(await gateway.previewPage('malo')).toBeNull();
    expect(inits[0]!.cache).toBe('no-store');
    expect(api.calls[0]!.headers.get('Authorization')).toBeNull();
  });

  it('los globales llevan las etiquetas del idioma y faltantes quedan en null', async () => {
    const api = new FakeApi().on(
      'GET /cms/globals',
      okData({ header: { menu: [] }, footer: null, announcement: null, contact: null }),
    );
    const { gateway, inits } = gatewayFor(api);

    expect(await gateway.publicGlobals('en')).toEqual({
      header: { menu: [] },
      footer: null,
      announcement: null,
      contact: null,
    });
    expect(inits[0]).toMatchObject({
      next: { tags: ['cms', 'cms:globals', 'cms:globals:en'] },
    });
  });
});

describe('ApiCmsGateway · panel', () => {
  it('el listado manda filtros, orden con signo y el token de la sesión', async () => {
    const api = new FakeApi().on('GET /admin/cms/pages', okData({ items: [], total: 0 }));
    const { gateway, inits } = gatewayFor(api);

    await gateway.listPages({
      q: ' nos ',
      status: 'draft',
      locale: 'es',
      template: 'landing',
      sort: 'updatedAt',
      dir: 'desc',
      page: 2,
      perPage: 25,
    });

    const call = api.calls[0]!;
    expect(Object.fromEntries(call.query)).toEqual({
      q: 'nos',
      status: 'draft',
      locale: 'es',
      template: 'landing',
      sort: '-updatedAt',
      page: '2',
      perPage: '25',
    });
    expect(call.headers.get('Authorization')).toBe('Bearer tok-1');
    expect(inits[0]!.cache).toBe('no-store');
  });

  it('guardar el borrador manda la versión base y devuelve el conflicto como resultado', async () => {
    const api = new FakeApi().on('PUT /admin/cms/pages/p1/draft', (call) =>
      (call.json as { baseVersionNo: number }).baseVersionNo === 3
        ? okData({ versionNo: 4, contentSha1: 'abc', created: true })
        : errorBody(409, 'concurrency_conflict', 'otra persona guardó', {
            baseVersionNo: 2,
            currentVersionNo: 3,
          }),
    );
    const { gateway } = gatewayFor(api);
    const content = resolved.content as never;

    expect(await gateway.saveDraft('p1', { content, baseVersionNo: 3, autosave: true })).toEqual({
      ok: true,
      value: { versionNo: 4, contentSha1: 'abc', created: true },
    });
    const conflict = await gateway.saveDraft('p1', { content, baseVersionNo: 2, autosave: false });
    expect(conflict.ok).toBe(false);
    if (!conflict.ok) {
      expect(conflict.error.code).toBe('concurrency_conflict');
      expect(conflict.error.details['currentVersionNo']).toBe(3);
    }
    expect(api.calls[0]!.json).toEqual({
      content: resolved.content,
      baseVersionNo: 3,
      autosave: true,
    });
  });

  it('una página inexistente es null y un motivo de validación llega en details.reason', async () => {
    const api = new FakeApi().on('GET /admin/cms/pages/zz', errorBody(404, 'not_found')).on(
      'POST /admin/cms/pages',
      errorBody(422, 'validation_failed', 'reservada', {
        reason: 'reserved_path',
        segment: 'allies',
        fields: { path: ['La ruta "/allies" está reservada'] },
      }),
    );
    const { gateway } = gatewayFor(api);

    expect(await gateway.getPage('zz')).toBeNull();
    const created = await gateway.createPage({ locale: 'es', path: '/allies/x', title: 'X' });
    expect(created.ok).toBe(false);
    if (!created.ok) expect(created.error.details['reason']).toBe('reserved_path');
  });

  it('publicar, programar, despublicar, restaurar y pedir el token de vista previa', async () => {
    const api = new FakeApi()
      .on(
        'POST /admin/cms/pages/p1/publish',
        okData({
          status: 'scheduled',
          versionNo: 4,
          publishedAt: null,
          publishAt: '2027-02-01T15:00:00.000Z',
          unpublishAt: null,
        }),
      )
      .on('POST /admin/cms/pages/p1/unpublish', okData(null))
      .on('POST /admin/cms/pages/p1/restore', okData({ versionNo: 7 }))
      .on(
        'POST /admin/cms/pages/p1/preview-token',
        okData({
          url: 'http://front/api/draft?token=t',
          token: 't',
          path: '/es/x',
          expiresAt: 'z',
        }),
      );
    const { gateway } = gatewayFor(api);

    const published = await gateway.publish('p1', { publishAt: '2027-02-01T15:00:00.000Z' });
    expect(published.ok && published.value.status).toBe('scheduled');
    expect((await gateway.unpublish('p1')).ok).toBe(true);
    expect(await gateway.restore('p1', 2)).toEqual({ ok: true, value: { versionNo: 7 } });
    const token = await gateway.previewToken('p1', { ttlMinutes: 30 });
    expect(token.ok && token.value.token).toBe('t');
    expect(api.calls.map((c) => c.json)).toEqual([
      { publishAt: '2027-02-01T15:00:00.000Z' },
      undefined,
      { versionNo: 2 },
      { ttlMinutes: 30 },
    ]);
  });

  it('la traducción manda el idioma destino', async () => {
    const api = new FakeApi().on(
      'POST /admin/cms/pages/p1/translate',
      okData({ pageId: 'p2' }, 201),
    );
    const { gateway } = gatewayFor(api);

    expect(await gateway.translatePage('p1', 'en')).toEqual({ ok: true, value: { pageId: 'p2' } });
    expect(api.calls[0]!.json).toEqual({ targetLocale: 'en' });
  });

  it('los globales se leen, guardan y publican por idioma', async () => {
    const state = {
      key: 'announcement',
      locale: 'es',
      draft: { enabled: true },
      published: null,
      hasUnpublishedChanges: true,
      publishedAt: null,
      updatedBy: null,
      updatedAt: null,
    };
    const api = new FakeApi()
      .on('GET /admin/cms/globals/announcement', okData(state))
      .on('PUT /admin/cms/globals/announcement', okData(state))
      .on('POST /admin/cms/globals/announcement/publish', okData(null));
    const { gateway } = gatewayFor(api);

    expect(await gateway.getGlobal('announcement', 'es')).toEqual(state);
    await gateway.saveGlobal('announcement', 'es', { enabled: true });
    await gateway.publishGlobal('announcement', 'es');
    expect(api.calls[0]!.query.get('locale')).toBe('es');
    expect(api.calls[1]!.json).toEqual({ locale: 'es', content: { enabled: true } });
    expect(api.calls[2]!.json).toEqual({ locale: 'es' });
  });
});

describe('ApiCmsGateway · medios', () => {
  it('sube varios archivos como files[] con la carpeta', async () => {
    const api = new FakeApi().on(
      'POST /admin/media',
      okData({ items: [{ id: 'm1' }, { id: 'm2' }] }, 201),
    );
    const { gateway } = gatewayFor(api);
    const file = (name: string) => ({
      fileName: name,
      contentType: 'image/png',
      data: new Uint8Array([0x89, 0x50, 0x4e, 0x47]),
    });

    const result = await gateway.uploadMedia([file('a.png'), file('b.png')], 'f1');

    expect(result.ok && result.value.map((m) => m.id)).toEqual(['m1', 'm2']);
    const form = api.calls[0]!.form!;
    expect(form.get('folderId')).toBe('f1');
    expect((form.get('files[0]') as File).name).toBe('a.png');
    expect((form.get('files[1]') as File).name).toBe('b.png');
  });

  it('un archivo inválido o en uso vuelve como resultado con sus detalles', async () => {
    const api = new FakeApi()
      .on(
        'POST /admin/media',
        errorBody(422, 'upload_invalid', 'SVG', { file: 0, name: 'logo.svg' }),
      )
      .on(
        'DELETE /admin/media/m1',
        errorBody(409, 'invalid_transition', 'en uso', {
          reason: 'media_in_use',
          usages: [{ entityType: 'page', entityId: 'p1', label: 'Nosotros (es)' }],
        }),
      );
    const { gateway } = gatewayFor(api);

    const upload = await gateway.uploadMedia([
      { fileName: 'logo.svg', contentType: 'image/svg+xml', data: new Uint8Array([60]) },
    ]);
    expect(!upload.ok && upload.error.code).toBe('upload_invalid');
    expect(!upload.ok && upload.error.details['name']).toBe('logo.svg');

    const removal = await gateway.deleteMedia('m1');
    expect(!removal.ok && removal.error.details['reason']).toBe('media_in_use');
  });

  it('el listado manda carpeta, tipo y orden; los usos y carpetas son listas', async () => {
    const api = new FakeApi()
      .on('GET /admin/media', okData({ items: [], total: 0 }))
      .on('GET /admin/media/m1/usage', okData([{ entityType: 'page', entityId: 'p1', label: 'X' }]))
      .on('GET /admin/media/folders', okData([]));
    const { gateway } = gatewayFor(api);

    await gateway.listMedia({ folderId: 'root', type: 'image', sort: 'createdAt', dir: 'desc' });
    expect(Object.fromEntries(api.calls[0]!.query)).toEqual({
      folderId: 'root',
      type: 'image',
      sort: '-createdAt',
    });
    expect(await gateway.mediaUsage('m1')).toHaveLength(1);
    expect(await gateway.listFolders()).toEqual([]);
  });
});
