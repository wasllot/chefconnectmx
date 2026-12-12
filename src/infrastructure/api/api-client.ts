import type { UploadedFile } from '@/application/uploads';
import { DomainError, ERROR_CODES, type ErrorCode } from '@/domain/shared/errors';
import { err, ok, type Result } from '@/domain/shared/result';

/** Prefijo de la versión vigente de la API (contrato en docs/API.md). */
export const API_PREFIX = '/api/v1';

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

/** Entrega el token de la sesión actual (o `null`). En runtime lo lee de la cookie de la petición. */
export type TokenProvider = () => Promise<string | null | undefined>;

/** IP del visitante de la petición actual (o `null` si no se sabe, p. ej. fuera de una petición). */
export type ClientIpProvider = () => Promise<string | null>;

export type QueryValue =
  string | number | boolean | null | undefined | ReadonlyArray<string | number>;

export type FormValue = string | number | boolean | null | undefined | ReadonlyArray<string>;

export type ApiErrorKind =
  /** No hubo respuesta (DNS, conexión rechazada, TLS…). */
  | 'network'
  /** La API no respondió a tiempo. */
  | 'timeout'
  /** La API respondió con un error de servidor (5xx) sin un código de negocio reconocible. */
  | 'server'
  /** La respuesta no cumple el contrato (no es JSON, falta `data`, un monto no es entero…). */
  | 'invalid_response'
  /** Operación que no existe con la API (el front no la necesita). */
  | 'unsupported';

/**
 * Fallo técnico al hablar con la API: no es un resultado de negocio. Los adaptadores lo dejan subir (como hoy lo
 * harían los adaptadores de PostgreSQL ante una base caída) y solo los fallos de negocio se vuelven `Result`.
 */
export class ApiError extends Error {
  constructor(
    readonly kind: ApiErrorKind,
    message: string,
    readonly status: number | null = null,
    readonly apiCode: string | null = null,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

export interface ApiRequest {
  /** Parámetros de la URL. Los `undefined`/`null` se omiten; los arreglos se unen con comas. */
  readonly query?: Readonly<Record<string, QueryValue>>;
  /** Cuerpo JSON. `Date` y `Money` se serializan solos (ISO y centavos). */
  readonly json?: unknown;
  /** Cuerpo `multipart/form-data`: campos de texto y archivos. */
  readonly multipart?: {
    readonly fields?: Readonly<Record<string, FormValue>>;
    readonly files?: Readonly<Record<string, UploadedFile | null | undefined>>;
  };
  /** `session` (por omisión): envía el token de la sesión si existe. `none`: nunca envía credenciales. */
  readonly auth?: 'session' | 'none';
  /** Token explícito: tiene prioridad sobre el proveedor (la identidad lo usa al abrir/cerrar sesión). */
  readonly token?: string | null;
  readonly timeoutMs?: number;
  /**
   * Caché de datos de Next para lecturas públicas (contenido del CMS): etiquetas para `revalidateTag` y vida máxima en
   * segundos. Solo se aplica con `auth: 'none'` (una respuesta personal nunca se guarda); sin esto, `no-store`.
   */
  readonly cache?: { readonly tags: readonly string[]; readonly revalidate: number };
}

export interface ApiClientOptions {
  /** Base de la API sin `/api/v1` ni barra final, p. ej. `http://localhost:8000`. */
  readonly baseUrl: string;
  readonly tokenProvider: TokenProvider;
  /**
   * IP del visitante y clave de servicio (`INTERNAL_API_KEY`). Todas las llamadas salen del servidor del front, así que sin
   * esto la API vería a todos los visitantes con la misma IP y compartirían sus límites de uso (los intentos de inicio de
   * sesión, por ejemplo). La API solo acepta `X-Client-Ip` si viene con la clave válida.
   */
  readonly clientIp?: { readonly provider: ClientIpProvider; readonly internalKey: string };
  /** Para pruebas. Por omisión, el `fetch` global. */
  readonly fetch?: typeof fetch;
  /** Tiempo máximo de una llamada JSON. */
  readonly timeoutMs?: number;
  /** Tiempo máximo de una subida de archivos (hasta 5 documentos de 8 MB). */
  readonly uploadTimeoutMs?: number;
}

const DEFAULT_TIMEOUT_MS = 15_000;
const DEFAULT_UPLOAD_TIMEOUT_MS = 60_000;

const KNOWN_ERROR_CODES: ReadonlySet<string> = new Set(ERROR_CODES);
const isErrorCode = (value: unknown): value is ErrorCode =>
  typeof value === 'string' && KNOWN_ERROR_CODES.has(value);

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value);

/**
 * Traduce un error HTTP de la API a un `DomainError`. Un código de negocio conocido pasa tal cual; los de transporte
 * (`unauthenticated`, `too_many_requests`, `http_error`…) se reducen al código del dominio que mejor se explica en la
 * interfaz, conservando el original en `details.apiCode`. `null` si es un fallo de servidor sin código de negocio
 * (eso es un error técnico, no un resultado).
 */
export function toDomainError(status: number, body: unknown): DomainError | null {
  const envelope = isRecord(body) && isRecord(body['error']) ? body['error'] : null;
  const apiCode = typeof envelope?.['code'] === 'string' ? envelope['code'] : null;
  const message = typeof envelope?.['message'] === 'string' ? envelope['message'] : undefined;
  const details = isRecord(envelope?.['details']) ? envelope['details'] : {};

  if (isErrorCode(apiCode)) return new DomainError(apiCode, message, details);
  if (status >= 500) return null;

  const mapped: ErrorCode =
    apiCode === 'unauthenticated' || status === 401 || status === 403
      ? 'forbidden'
      : status === 404
        ? 'not_found'
        : status === 413
          ? 'upload_invalid' // el archivo (o el conjunto) excede el límite del servidor
          : status === 422
            ? 'validation_failed'
            : // 429 (`too_many_requests`) y cualquier otro 4xx: "Ocurrió un error inesperado. Inténtalo de nuevo."
              'invariant_violation';
  return new DomainError(mapped, message, { ...details, apiCode: apiCode ?? 'http_error', status });
}

const isAbort = (error: unknown): boolean =>
  error instanceof Error && (error.name === 'TimeoutError' || error.name === 'AbortError');

/** Cliente HTTP de la API de Laravel: sobre `{data}` / `{error}`, token Bearer, JSON y multipart. */
export class ApiClient {
  private readonly base: string;
  private readonly fetchImpl: typeof fetch;
  private readonly timeoutMs: number;
  private readonly uploadTimeoutMs: number;
  private readonly tokenProvider: TokenProvider;
  private readonly clientIp: ApiClientOptions['clientIp'];

  constructor(options: ApiClientOptions) {
    // Tolera una base que ya incluya el prefijo de la versión.
    this.base = options.baseUrl.replace(/\/+$/, '').replace(/\/api\/v1$/, '');
    this.tokenProvider = options.tokenProvider;
    this.clientIp = options.clientIp;
    this.fetchImpl = options.fetch ?? ((input, init) => fetch(input, init));
    this.timeoutMs = options.timeoutMs ?? DEFAULT_TIMEOUT_MS;
    this.uploadTimeoutMs = options.uploadTimeoutMs ?? DEFAULT_UPLOAD_TIMEOUT_MS;
  }

  /** Token de la sesión actual (para claves de caché que no deben cruzar personas). */
  async currentToken(): Promise<string | null> {
    return (await this.tokenProvider()) ?? null;
  }

  /**
   * Llama a la API y traduce el sobre: éxito → `ok(data)`; error de negocio → `err(DomainError)`.
   * Lanza `ApiError` ante fallos técnicos (red, tiempo, 5xx sin código de negocio, respuesta fuera de contrato).
   */
  async request<T>(method: HttpMethod, path: string, request: ApiRequest = {}): Promise<Result<T>> {
    const response = await this.raw(method, path, request);
    let text: string;
    try {
      text = await response.text();
    } catch (error) {
      throw this.transportFailure(error, method, path);
    }

    let body: unknown;
    let parsed = true;
    if (text.trim() === '') body = undefined;
    else {
      try {
        body = JSON.parse(text);
      } catch {
        parsed = false;
      }
    }

    if (response.ok) {
      if (!parsed) {
        throw new ApiError(
          'invalid_response',
          `${method} ${path}: la respuesta no es JSON`,
          response.status,
        );
      }
      if (body === undefined) return ok(null as T); // 204
      if (!isRecord(body) || !('data' in body)) {
        throw new ApiError(
          'invalid_response',
          `${method} ${path}: falta "data" en la respuesta`,
          response.status,
        );
      }
      return ok(body['data'] as T);
    }

    const failure = toDomainError(response.status, parsed ? body : undefined);
    if (failure) return err(failure);
    const apiCode =
      isRecord(body) && isRecord(body['error']) && typeof body['error']['code'] === 'string'
        ? body['error']['code']
        : null;
    throw new ApiError(
      'server',
      `${method} ${path}: error ${response.status} de la API${apiCode ? ` (${apiCode})` : ''}`,
      response.status,
      apiCode,
    );
  }

  /** `GET` que devuelve el valor o lanza si la API respondió con un error (para lectores que no tienen `Result`). */
  async read<T>(path: string, request?: ApiRequest): Promise<T> {
    return unwrap(await this.request<T>('GET', path, request));
  }

  /** Como `read`, pero un `404 not_found` es `null` (perfil, reserva o estudio que no existe). */
  async readOrNull<T>(path: string, request?: ApiRequest): Promise<T | null> {
    const result = await this.request<T>('GET', path, request);
    if (!result.ok && result.error.code === 'not_found') return null;
    return unwrap(result);
  }

  /**
   * Respuesta cruda, sin interpretar el sobre (descargas que se reenvían tal cual). Solo lanza por fallos de red
   * o de tiempo; el estado HTTP lo evalúa quien llama.
   */
  async raw(method: HttpMethod, path: string, request: ApiRequest = {}): Promise<Response> {
    const headers = new Headers({ Accept: 'application/json' });
    const token =
      request.auth === 'none'
        ? null
        : request.token !== undefined
          ? request.token
          : await this.currentToken();
    if (token) headers.set('Authorization', `Bearer ${token}`);

    let httpMethod: HttpMethod = method;
    let body: BodyInit | undefined;
    let timeoutMs = request.timeoutMs ?? this.timeoutMs;

    if (request.multipart) {
      const form = buildForm(request.multipart.fields, request.multipart.files);
      if (method !== 'POST') {
        // PHP solo llena `$_POST`/`$_FILES` en un POST: PUT/PATCH/DELETE con multipart se envían como POST con
        // la sobrescritura de método que Laravel entiende (campo `_method` y encabezado).
        form.set('_method', method);
        headers.set('X-HTTP-Method-Override', method);
        httpMethod = 'POST';
      }
      body = form;
      timeoutMs = request.timeoutMs ?? this.uploadTimeoutMs;
    } else if (request.json !== undefined) {
      headers.set('Content-Type', 'application/json');
      body = JSON.stringify(request.json);
    }

    // Solo lo público y sin credenciales puede ir a la caché de datos de Next (con sus etiquetas).
    const cache = request.auth === 'none' && method === 'GET' ? request.cache : undefined;
    // La IP del visitante no va en lo que se cachea: la caché de `fetch` usa las cabeceras en su clave.
    if (!cache && this.clientIp) {
      const ip = await this.clientIp.provider();
      if (ip) {
        headers.set('X-Client-Ip', ip);
        headers.set('X-Internal-Key', this.clientIp.internalKey);
      }
    }
    try {
      return await this.fetchImpl(this.url(path, request.query), {
        method: httpMethod,
        headers,
        ...(body !== undefined ? { body } : {}),
        ...(cache
          ? { next: { tags: [...cache.tags], revalidate: cache.revalidate } }
          : { cache: 'no-store' as const }),
        signal: AbortSignal.timeout(timeoutMs),
      });
    } catch (error) {
      throw this.transportFailure(error, method, path);
    }
  }

  private transportFailure(error: unknown, method: string, path: string): ApiError {
    if (isAbort(error))
      return new ApiError('timeout', `${method} ${path}: la API no respondió a tiempo`);
    const reason = error instanceof Error ? error.message : String(error);
    return new ApiError('network', `${method} ${path}: no se pudo conectar con la API (${reason})`);
  }

  private url(path: string, query?: Readonly<Record<string, QueryValue>>): string {
    const url = new URL(`${this.base}${API_PREFIX}${path}`);
    for (const [key, value] of Object.entries(query ?? {})) {
      if (value === undefined || value === null) continue;
      url.searchParams.set(key, Array.isArray(value) ? value.join(',') : String(value));
    }
    return url.toString();
  }
}

/** Valor de un `Result` de la API o error: para lectores, donde un fallo de negocio no tiene por dónde volver. */
export function unwrap<T>(result: Result<T>): T {
  if (result.ok) return result.value;
  throw result.error;
}

/** `Result` con el valor transformado (los errores pasan igual). */
export function mapResult<T, U>(result: Result<T>, fn: (value: T) => U): Result<U> {
  return result.ok ? ok(fn(result.value)) : result;
}

/**
 * Arma el `multipart/form-data`: texto con el nombre del campo del `*Input`, arreglos como `campo[]` repetido
 * (así Laravel los lee como arreglo), `null`/`undefined` omitidos y archivos como partes del formulario.
 */
export function buildForm(
  fields: Readonly<Record<string, FormValue>> = {},
  files: Readonly<Record<string, UploadedFile | null | undefined>> = {},
): FormData {
  const form = new FormData();
  for (const [name, value] of Object.entries(fields)) {
    if (value === undefined || value === null) continue;
    if (Array.isArray(value)) {
      for (const item of value) form.append(`${name}[]`, item);
    } else {
      form.append(name, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
    }
  }
  for (const [name, file] of Object.entries(files)) {
    if (!file) continue;
    // Se copia a un ArrayBuffer propio: `Uint8Array` puede apuntar a un buffer compartido más grande.
    const bytes = new Uint8Array(file.data.byteLength);
    bytes.set(file.data);
    form.append(name, new Blob([bytes], { type: file.contentType }), file.fileName);
  }
  return form;
}
