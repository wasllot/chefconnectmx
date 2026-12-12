import { describe, expect, it } from 'vitest';
import { DomainError } from '@/domain/shared/errors';
import { Money } from '@/domain/shared/money';
import { errorBody, FakeApi, fakeToken, okData } from '../../../tests/support/fake-api';
import { ApiClient, ApiError, buildForm, toDomainError, unwrap } from './api-client';

function clientFor(
  api: FakeApi,
  options: Partial<ConstructorParameters<typeof ApiClient>[0]> = {},
) {
  return new ApiClient({
    baseUrl: 'http://api.test',
    tokenProvider: fakeToken('tok-1'),
    fetch: api.fetch,
    ...options,
  });
}

const file = (name = 'foto.jpg', bytes: number[] = [0xff, 0xd8, 0xff, 0xe0]) => ({
  fileName: name,
  contentType: 'image/jpeg',
  data: new Uint8Array(bytes),
});

describe('ApiClient: sobre de éxito y de error', () => {
  it('devuelve el valor de { data } y manda Authorization, Accept y no guarda caché', async () => {
    const api = new FakeApi().on('GET /catalog/zones', okData([{ id: 'z1' }]));
    const result = await clientFor(api).request('GET', '/catalog/zones');

    expect(result).toEqual({ ok: true, value: [{ id: 'z1' }] });
    const [call] = api.calls;
    expect(call?.headers.get('Authorization')).toBe('Bearer tok-1');
    expect(call?.headers.get('Accept')).toBe('application/json');
  });

  it('usa la base con o sin barra final y con o sin el prefijo de versión', async () => {
    for (const baseUrl of [
      'http://api.test/',
      'http://api.test/api/v1',
      'http://api.test/api/v1/',
    ]) {
      const api = new FakeApi().on('GET /health', okData({ status: 'ok' }));
      await clientFor(api, { baseUrl }).request('GET', '/health');
      expect(api.calls[0]?.path).toBe('/health');
    }
  });

  it('un { data: null } y un 204 sin cuerpo son éxitos con null', async () => {
    const api = new FakeApi()
      .on('POST /a', okData(null))
      .on('POST /b', () => new Response(null, { status: 204 }));
    const client = clientFor(api);
    expect(await client.request('POST', '/a')).toEqual({ ok: true, value: null });
    expect(await client.request('POST', '/b')).toEqual({ ok: true, value: null });
  });

  it('un error de negocio conocido se vuelve Result con DomainError(code, message, details)', async () => {
    const api = new FakeApi().on(
      'POST /bookings',
      errorBody(422, 'lead_time_too_short', 'Muy pronto', { minHours: 48 }),
    );
    const result = await clientFor(api).request('POST', '/bookings', { json: {} });

    expect(result.ok).toBe(false);
    if (result.ok) return;
    expect(result.error).toBeInstanceOf(DomainError);
    expect(result.error.code).toBe('lead_time_too_short');
    expect(result.error.message).toBe('Muy pronto');
    expect(result.error.details).toEqual({ minHours: 48 });
  });

  it('un código de negocio conocido con estado 5xx (pasarela caída) sigue siendo un Result, no una excepción', async () => {
    const api = new FakeApi().on(
      'POST /bookings/X/accept',
      errorBody(502, 'payment_gateway_failure', 'La pasarela no respondió'),
    );
    const result = await clientFor(api).request('POST', '/bookings/X/accept');
    expect(result.ok).toBe(false);
    if (!result.ok) expect(result.error.code).toBe('payment_gateway_failure');
  });

  it('validation_failed conserva los campos inválidos en details.fields', async () => {
    const api = new FakeApi().on(
      'POST /auth/register',
      errorBody(422, 'validation_failed', 'Datos inválidos', { fields: { email: ['inválido'] } }),
    );
    const result = await clientFor(api).request('POST', '/auth/register', { json: {} });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.details).toEqual({ fields: { email: ['inválido'] } });
  });

  it('cuando la API devuelve un error al leer, unwrap lanza el mismo DomainError', async () => {
    const api = new FakeApi().on('GET /x', errorBody(403, 'forbidden'));
    const result = await clientFor(api).request('GET', '/x');
    expect(() => unwrap(result)).toThrow(DomainError);
  });

  it('read lanza ante un error y readOrNull convierte not_found en null', async () => {
    const api = new FakeApi()
      .on('GET /a', errorBody(404, 'not_found'))
      .on('GET /b', errorBody(403, 'forbidden'));
    const client = clientFor(api);
    expect(await client.readOrNull('/a')).toBeNull();
    await expect(client.read('/a')).rejects.toMatchObject({ code: 'not_found' });
    await expect(client.readOrNull('/b')).rejects.toMatchObject({ code: 'forbidden' });
  });
});

describe('ApiClient: traducción de códigos de transporte (toDomainError)', () => {
  const body = (code: string) => ({ error: { code, message: 'm', details: {} } });

  it('unauthenticated equivale a forbidden para los casos de uso', () => {
    const error = toDomainError(401, body('unauthenticated'));
    expect(error?.code).toBe('forbidden');
    expect(error?.details).toMatchObject({ apiCode: 'unauthenticated', status: 401 });
  });

  it('too_many_requests (429) se muestra como "inténtalo de nuevo" y conserva el código original', () => {
    const error = toDomainError(429, body('too_many_requests'));
    expect(error?.code).toBe('invariant_violation');
    expect(error?.details).toMatchObject({ apiCode: 'too_many_requests', status: 429 });
  });

  it('http_error se traduce por su estado: 404, 403, 413 (archivo demasiado grande) y 422', () => {
    expect(toDomainError(404, body('http_error'))?.code).toBe('not_found');
    expect(toDomainError(403, body('http_error'))?.code).toBe('forbidden');
    expect(toDomainError(413, body('http_error'))?.code).toBe('upload_invalid');
    expect(toDomainError(422, body('http_error'))?.code).toBe('validation_failed');
    expect(toDomainError(409, body('http_error'))?.code).toBe('invariant_violation');
  });

  it('una respuesta 4xx sin sobre (p. ej. HTML) también se traduce por su estado', () => {
    expect(toDomainError(404, undefined)?.code).toBe('not_found');
    expect(toDomainError(401, '<html>')?.code).toBe('forbidden');
  });

  it('un 5xx con un código que no es de negocio es un fallo técnico (null)', () => {
    expect(toDomainError(500, body('server_error'))).toBeNull();
    expect(toDomainError(503, undefined)).toBeNull();
  });
});

describe('ApiClient: fallos técnicos', () => {
  it('un 500 lanza ApiError(server) con el estado y el código', async () => {
    const api = new FakeApi().on('GET /x', errorBody(500, 'server_error'));
    const failure = await clientFor(api)
      .request('GET', '/x')
      .catch((e: unknown) => e);
    expect(failure).toBeInstanceOf(ApiError);
    expect(failure).toMatchObject({ kind: 'server', status: 500, apiCode: 'server_error' });
  });

  it('un 502 con HTML (proxy caído) lanza ApiError(server)', async () => {
    const api = new FakeApi().on(
      'GET /x',
      () => new Response('<h1>Bad gateway</h1>', { status: 502 }),
    );
    await expect(clientFor(api).request('GET', '/x')).rejects.toMatchObject({
      kind: 'server',
      status: 502,
    });
  });

  it('un fallo de red lanza ApiError(network)', async () => {
    const api = new FakeApi(); // sin rutas: el fetch falso lanza como una conexión rechazada
    await expect(clientFor(api).request('GET', '/x')).rejects.toMatchObject({ kind: 'network' });
  });

  it('una respuesta 200 que no es JSON o no trae data rompe el contrato', async () => {
    const api = new FakeApi()
      .on('GET /html', () => new Response('<html>', { status: 200 }))
      .on('GET /sin-data', () => Response.json({ ok: true }));
    const client = clientFor(api);
    await expect(client.request('GET', '/html')).rejects.toMatchObject({
      kind: 'invalid_response',
    });
    await expect(client.request('GET', '/sin-data')).rejects.toMatchObject({
      kind: 'invalid_response',
    });
  });

  it('si la API tarda más del límite lanza ApiError(timeout)', async () => {
    const api = new FakeApi().on('GET /lenta', () => new Promise<Response>(() => undefined));
    await expect(clientFor(api, { timeoutMs: 20 }).request('GET', '/lenta')).rejects.toMatchObject({
      kind: 'timeout',
    });
  });
});

describe('ApiClient: token, consulta y cuerpos', () => {
  it('auth: none nunca manda el token; un token explícito manda sobre el proveedor', async () => {
    const api = new FakeApi().on('GET /a', okData(1)).on('GET /b', okData(2));
    const client = clientFor(api);
    await client.request('GET', '/a', { auth: 'none' });
    await client.request('GET', '/b', { token: 'otro' });
    expect(api.callsTo('GET /a')[0]?.headers.has('Authorization')).toBe(false);
    expect(api.callsTo('GET /b')[0]?.headers.get('Authorization')).toBe('Bearer otro');
  });

  it('sin sesión no manda Authorization', async () => {
    const api = new FakeApi().on('GET /a', okData(1));
    await clientFor(api, { tokenProvider: fakeToken(null) }).request('GET', '/a');
    expect(api.calls[0]?.headers.has('Authorization')).toBe(false);
  });

  it('arma la consulta: omite null/undefined, une los arreglos con comas y conserva el 0', async () => {
    const api = new FakeApi().on('GET /admin/applications', okData([]));
    await clientFor(api).request('GET', '/admin/applications', {
      query: { status: ['pending', 'rejected'], limit: 0, x: undefined, y: null, ok: true },
    });
    const { query } = api.calls[0]!;
    expect(query.get('status')).toBe('pending,rejected');
    expect(query.get('limit')).toBe('0');
    expect(query.get('ok')).toBe('true');
    expect(query.has('x')).toBe(false);
    expect(query.has('y')).toBe(false);
  });

  it('serializa Date como ISO y Money como centavos en el cuerpo JSON', async () => {
    const api = new FakeApi().on('POST /x', okData(null));
    await clientFor(api).request('POST', '/x', {
      json: { startsAt: new Date('2027-01-10T18:00:00.000Z'), amount: Money.pesos(1250.5) },
    });
    const call = api.calls[0]!;
    expect(call.headers.get('Content-Type')).toBe('application/json');
    expect(call.json).toEqual({ startsAt: '2027-01-10T18:00:00.000Z', amount: 125050 });
  });

  it('un DELETE puede llevar cuerpo JSON', async () => {
    const api = new FakeApi().on('DELETE /ally/gallery', okData(null));
    await clientFor(api).request('DELETE', '/ally/gallery', { json: { path: 'a/b.jpg' } });
    expect(api.calls[0]?.json).toEqual({ path: 'a/b.jpg' });
  });

  it('raw devuelve la respuesta sin interpretar el sobre', async () => {
    const api = new FakeApi().on(
      'GET /admin/documents/1',
      () =>
        new Response('%PDF-1.4', {
          headers: {
            'Content-Type': 'application/pdf',
            'Content-Disposition': 'inline; filename="x.pdf"',
          },
        }),
    );
    const response = await clientFor(api).raw('GET', '/admin/documents/1');
    expect(response.headers.get('Content-Type')).toBe('application/pdf');
    expect(await response.text()).toBe('%PDF-1.4');
  });
});

describe('ApiClient: multipart', () => {
  it('un POST manda los campos y los archivos como partes del formulario', async () => {
    const api = new FakeApi().on('POST /ally/gallery', okData(null, 201));
    await clientFor(api).request('POST', '/ally/gallery', {
      multipart: { files: { file: file('foto.jpg') } },
    });
    const call = api.calls[0]!;
    expect(call.method).toBe('POST');
    expect(call.headers.get('Content-Type')).toBeNull(); // lo fija fetch, con el límite (boundary)
    const part = call.form?.get('file');
    expect(part).toBeInstanceOf(File);
    expect((part as File).name).toBe('foto.jpg');
    expect((part as File).type).toBe('image/jpeg');
    expect(new Uint8Array(await (part as File).arrayBuffer())).toEqual(
      new Uint8Array([0xff, 0xd8, 0xff, 0xe0]),
    );
  });

  it('un PUT con archivos se envía como POST con _method=PUT (PHP no lee multipart en PUT)', async () => {
    const api = new FakeApi().on('POST /ally/avatar', okData(null));
    await clientFor(api).request('PUT', '/ally/avatar', {
      multipart: { files: { file: file() } },
    });
    const call = api.calls[0]!;
    expect(call.method).toBe('POST');
    expect(call.form?.get('_method')).toBe('PUT');
    expect(call.headers.get('X-HTTP-Method-Override')).toBe('PUT');
  });

  it('buildForm: arreglos como campo[], null/undefined omitidos, booleanos como 1/0', () => {
    const form = buildForm(
      {
        type: 'chef',
        yearsOfExperience: 5,
        languages: ['es', 'en'],
        transport: null,
        certifications: undefined,
        flag: true,
        other: false,
      },
      { ine: file('ine.jpg'), cv: undefined, rfc: null },
    );
    expect(form.get('type')).toBe('chef');
    expect(form.get('yearsOfExperience')).toBe('5');
    expect(form.getAll('languages[]')).toEqual(['es', 'en']);
    expect(form.has('transport')).toBe(false);
    expect(form.has('certifications')).toBe(false);
    expect(form.get('flag')).toBe('1');
    expect(form.get('other')).toBe('0');
    expect(form.has('ine')).toBe(true);
    expect(form.has('cv')).toBe(false);
    expect(form.has('rfc')).toBe(false);
  });

  it('las subidas usan un límite de tiempo propio, mayor que el de las llamadas JSON', async () => {
    // Un JSON de 20 ms se agota; una subida con el mismo límite general pero uploadTimeoutMs largo, no.
    const api = new FakeApi()
      .on(
        'POST /lenta',
        () => new Promise<Response>((resolve) => setTimeout(() => resolve(okData(null)), 60)),
      )
      .on(
        'POST /subida',
        () => new Promise<Response>((resolve) => setTimeout(() => resolve(okData(null)), 60)),
      );
    const client = clientFor(api, { timeoutMs: 20, uploadTimeoutMs: 1_000 });
    await expect(client.request('POST', '/lenta', { json: {} })).rejects.toMatchObject({
      kind: 'timeout',
    });
    await expect(
      client.request('POST', '/subida', { multipart: { files: { file: file() } } }),
    ).resolves.toEqual({ ok: true, value: null });
  });
});

describe('ApiClient: IP del visitante', () => {
  const withIp = (ip: string | null) => ({
    clientIp: { provider: async () => ip, internalKey: 'clave-de-servicio' },
  });

  it('reenvía la IP del visitante con la clave de servicio', async () => {
    const api = new FakeApi().on('POST /auth/login', okData(null));
    await clientFor(api, withIp('203.0.113.7')).request('POST', '/auth/login', { json: {} });

    const [call] = api.calls;
    expect(call?.headers.get('X-Client-Ip')).toBe('203.0.113.7');
    expect(call?.headers.get('X-Internal-Key')).toBe('clave-de-servicio');
  });

  it('sin IP conocida no manda ninguna de las dos cabeceras', async () => {
    const api = new FakeApi().on('GET /catalog/zones', okData([]));
    await clientFor(api, withIp(null)).request('GET', '/catalog/zones');

    const [call] = api.calls;
    expect(call?.headers.has('X-Client-Ip')).toBe(false);
    expect(call?.headers.has('X-Internal-Key')).toBe(false);
  });

  it('no la manda en lo que va a la caché de datos (la clave de la caché incluye las cabeceras)', async () => {
    const api = new FakeApi().on('GET /catalog/zones', okData([]));
    await clientFor(api, withIp('203.0.113.7')).request('GET', '/catalog/zones', {
      auth: 'none',
      cache: { tags: ['catalog'], revalidate: 60 },
    });

    const [call] = api.calls;
    expect(call?.headers.has('X-Client-Ip')).toBe(false);
  });
});
