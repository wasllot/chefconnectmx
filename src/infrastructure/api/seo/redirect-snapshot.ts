import { RedirectMatcher, isRedirectSnapshot } from '@/domain/seo/redirects';

/**
 * Instantánea de redirecciones para el `proxy.ts` (`GET /cms/redirects/snapshot`), en memoria del proceso:
 *
 *  - se considera fresca `ttlMs` (45 s); después se pide con `If-None-Match` (la API responde 304 si no cambió);
 *  - una petición nunca espera más de `maxWaitMs` (300 ms): si la API tarda, se usa la última instantánea buena y la
 *    actualización sigue en segundo plano;
 *  - ante un error se conserva la última buena y se reintenta a los `retryAfterErrorMs` (10 s);
 *  - sin ninguna instantánea (API caída desde el arranque) no hay redirecciones: el sitio sigue funcionando.
 *
 * No usa `server-only` ni el contenedor: el proxy corre aparte del render.
 */
export interface RedirectSnapshotOptions {
  /** Base de la API sin `/api/v1`. */
  readonly apiUrl: string;
  readonly fetch?: typeof fetch;
  readonly now?: () => number;
  readonly ttlMs?: number;
  readonly maxWaitMs?: number;
  readonly retryAfterErrorMs?: number;
  readonly requestTimeoutMs?: number;
}

export class RedirectSnapshotSource {
  private matcher: RedirectMatcher | null = null;
  private etag: string | null = null;
  private version: string | null = null;
  private fetchedAt = Number.NEGATIVE_INFINITY;
  private inflight: Promise<void> | null = null;
  private readonly url: string;
  private readonly fetchImpl: typeof fetch;
  private readonly now: () => number;
  private readonly ttlMs: number;
  private readonly maxWaitMs: number;
  private readonly retryAfterErrorMs: number;
  private readonly requestTimeoutMs: number;

  constructor(options: RedirectSnapshotOptions) {
    const base = options.apiUrl.replace(/\/+$/, '').replace(/\/api\/v1$/, '');
    this.url = `${base}/api/v1/cms/redirects/snapshot`;
    this.fetchImpl = options.fetch ?? ((input, init) => fetch(input, init));
    this.now = options.now ?? Date.now;
    this.ttlMs = options.ttlMs ?? 45_000;
    this.maxWaitMs = options.maxWaitMs ?? 300;
    this.retryAfterErrorMs = options.retryAfterErrorMs ?? 10_000;
    this.requestTimeoutMs = options.requestTimeoutMs ?? 5_000;
  }

  /** Versión de la instantánea vigente (para diagnósticos y pruebas). */
  get currentVersion(): string | null {
    return this.version;
  }

  /** Reglas vigentes; actualiza si hace falta sin esperar más de `maxWaitMs`. */
  async current(): Promise<RedirectMatcher | null> {
    if (this.now() - this.fetchedAt < this.ttlMs) return this.matcher;
    this.inflight ??= this.refresh().finally(() => {
      this.inflight = null;
    });
    let timer: ReturnType<typeof setTimeout> | undefined;
    await Promise.race([
      this.inflight,
      new Promise<void>((resolve) => {
        timer = setTimeout(resolve, this.maxWaitMs);
      }),
    ]);
    clearTimeout(timer);
    return this.matcher;
  }

  private async refresh(): Promise<void> {
    try {
      const response = await this.fetchImpl(this.url, {
        headers: {
          Accept: 'application/json',
          ...(this.etag ? { 'If-None-Match': this.etag } : {}),
        },
        cache: 'no-store',
        signal: AbortSignal.timeout(this.requestTimeoutMs),
      });
      if (response.status === 304 && this.matcher) {
        this.fetchedAt = this.now();
        return;
      }
      if (!response.ok) throw new Error(`snapshot ${response.status}`);
      const body = (await response.json()) as { data?: unknown };
      if (!isRedirectSnapshot(body.data)) throw new Error('snapshot fuera de contrato');
      this.matcher = new RedirectMatcher(body.data.rules);
      this.version = body.data.version;
      this.etag = response.headers.get('ETag') ?? `"${body.data.version}"`;
      this.fetchedAt = this.now();
    } catch {
      // Se conserva la última instantánea buena y se reintenta pronto.
      this.fetchedAt = this.now() - this.ttlMs + this.retryAfterErrorMs;
    }
  }
}
