import { createHmac, timingSafeEqual } from 'node:crypto';

/** Ventana de validez del aviso de la API (API-CMS §6): un aviso con más de 5 minutos se rechaza (repetición). */
export const REVALIDATE_WINDOW_SECONDS = 5 * 60;
const MAX_TAGS = 200;
const MAX_TAG_LENGTH = 256;

export type RevalidationCheck =
  | { readonly ok: true; readonly tags: readonly string[]; readonly paths: readonly string[] }
  | { readonly ok: false; readonly status: 400 | 401 | 503; readonly reason: string };

/** Firma de un cuerpo: hex de HMAC-SHA256(cuerpo crudo, secreto). La usa la API y, en pruebas, quien simula a la API. */
export const signRevalidation = (rawBody: string, secret: string): string =>
  createHmac('sha256', secret).update(rawBody, 'utf8').digest('hex');

/** Comparación en tiempo constante de dos firmas hexadecimales. */
function sameSignature(expected: string, received: string): boolean {
  const a = Buffer.from(expected, 'hex');
  const b = Buffer.from(/^[0-9a-f]+$/i.test(received) ? received : '', 'hex');
  // `timingSafeEqual` exige el mismo largo; un largo distinto ya es una firma inválida (sin filtrar nada útil).
  if (a.length !== b.length || a.length === 0) return false;
  return timingSafeEqual(a, b);
}

/**
 * Verifica un aviso de revalidación de la API: firma HMAC-SHA256 del cuerpo **crudo** (`X-Signature`) comparada en tiempo
 * constante, `timestamp` del cuerpo (y de `X-Timestamp`, si viene, igual) dentro de la ventana de 5 minutos, y una lista de
 * etiquetas y rutas razonable. Sin secreto configurado, rechaza todo.
 */
export function verifyRevalidation(input: {
  readonly rawBody: string;
  readonly signature: string | null;
  readonly timestampHeader: string | null;
  readonly secret: string | undefined;
  /** Segundos Unix. */
  readonly now: number;
}): RevalidationCheck {
  if (!input.secret) return { ok: false, status: 503, reason: 'not_configured' };
  if (
    !input.signature ||
    !sameSignature(signRevalidation(input.rawBody, input.secret), input.signature)
  ) {
    return { ok: false, status: 401, reason: 'invalid_signature' };
  }

  let body: unknown;
  try {
    body = JSON.parse(input.rawBody);
  } catch {
    return { ok: false, status: 400, reason: 'invalid_body' };
  }
  if (typeof body !== 'object' || body === null)
    return { ok: false, status: 400, reason: 'invalid_body' };
  const { tags, paths, timestamp } = body as Record<string, unknown>;

  if (typeof timestamp !== 'number' || !Number.isFinite(timestamp)) {
    return { ok: false, status: 400, reason: 'invalid_timestamp' };
  }
  if (input.timestampHeader !== null && Number(input.timestampHeader) !== timestamp) {
    return { ok: false, status: 400, reason: 'invalid_timestamp' };
  }
  if (Math.abs(input.now - timestamp) > REVALIDATE_WINDOW_SECONDS) {
    return { ok: false, status: 401, reason: 'expired' };
  }

  const tagList = Array.isArray(tags) ? tags : [];
  const pathList = Array.isArray(paths) ? paths : [];
  if (tagList.length > MAX_TAGS || pathList.length > MAX_TAGS) {
    return { ok: false, status: 400, reason: 'too_many' };
  }
  const validTags = tagList.filter(
    (tag): tag is string =>
      typeof tag === 'string' && tag.length > 0 && tag.length <= MAX_TAG_LENGTH,
  );
  const validPaths = pathList.filter(
    (path): path is string =>
      typeof path === 'string' &&
      path.startsWith('/') &&
      !path.startsWith('//') &&
      path.length <= 512,
  );
  return { ok: true, tags: [...new Set(validTags)], paths: [...new Set(validPaths)] };
}
