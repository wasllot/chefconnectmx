import { describe, expect, it } from 'vitest';
import { signRevalidation, verifyRevalidation } from './revalidate';

const SECRET = 'secreto-de-prueba';
const NOW = 1_799_604_000;

function request(body: unknown, overrides: Partial<Parameters<typeof verifyRevalidation>[0]> = {}) {
  const rawBody = typeof body === 'string' ? body : JSON.stringify(body);
  return verifyRevalidation({
    rawBody,
    signature: signRevalidation(rawBody, SECRET),
    timestampHeader: String(NOW),
    secret: SECRET,
    now: NOW,
    ...overrides,
  });
}

describe('aviso de revalidación de la API (HMAC-SHA256 del cuerpo crudo)', () => {
  const body = {
    tags: ['cms:path:es:/nosotros', 'cms:sitemap', 'cms:path:es:/nosotros'],
    paths: ['/es/nosotros', '//evil', 'sin-barra'],
    timestamp: NOW,
  };

  it('acepta una firma válida y devuelve etiquetas y rutas sin repetir ni inválidas', () => {
    expect(request(body)).toEqual({
      ok: true,
      tags: ['cms:path:es:/nosotros', 'cms:sitemap'],
      paths: ['/es/nosotros'],
    });
  });

  it('la firma es sobre el cuerpo crudo: un byte distinto la invalida', () => {
    const raw = JSON.stringify(body);
    const result = verifyRevalidation({
      rawBody: `${raw} `,
      signature: signRevalidation(raw, SECRET),
      timestampHeader: null,
      secret: SECRET,
      now: NOW,
    });
    expect(result).toEqual({ ok: false, status: 401, reason: 'invalid_signature' });
  });

  it('rechaza firmas ausentes, mal formadas o con otro secreto', () => {
    expect(request(body, { signature: null })).toMatchObject({ ok: false, status: 401 });
    expect(request(body, { signature: 'zz' })).toMatchObject({ ok: false, status: 401 });
    expect(
      request(body, { signature: signRevalidation(JSON.stringify(body), 'otro') }),
    ).toMatchObject({ ok: false, status: 401 });
  });

  it('rechaza avisos de más de 5 minutos (en el pasado o el futuro)', () => {
    expect(request({ ...body, timestamp: NOW - 301 }, { timestampHeader: null })).toEqual({
      ok: false,
      status: 401,
      reason: 'expired',
    });
    expect(request({ ...body, timestamp: NOW + 301 }, { timestampHeader: null })).toMatchObject({
      reason: 'expired',
    });
    expect(request({ ...body, timestamp: NOW - 300 }, { timestampHeader: null }).ok).toBe(true);
  });

  it('exige que X-Timestamp coincida con el del cuerpo firmado', () => {
    expect(request(body, { timestampHeader: String(NOW - 1) })).toMatchObject({
      reason: 'invalid_timestamp',
    });
    expect(request({ tags: [] })).toMatchObject({ reason: 'invalid_timestamp' });
  });

  it('sin secreto configurado rechaza todo; un cuerpo que no es JSON es 400', () => {
    expect(request(body, { secret: undefined })).toEqual({
      ok: false,
      status: 503,
      reason: 'not_configured',
    });
    expect(request('no-json')).toEqual({ ok: false, status: 400, reason: 'invalid_body' });
  });
});
