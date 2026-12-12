import type { Logger } from '@/application/ports/system';
import type { AppConfig } from '@/config/env';
import { setMediaBaseUrl } from '@/lib/media-base';
import type { AppContainer } from '../app-container';
import { ConsoleLogger, SystemClock } from '../system/system-adapters';
import { ApiAdminReader } from './api-admin-reader';
import { ApiClient, ApiError, type ClientIpProvider, type TokenProvider } from './api-client';
import { ApiBookingOperations } from './api-booking-operations';
import { ApiBookingQueries } from './api-booking-queries';
import { ApiCatalogReader } from './api-catalog-reader';
import { ApiDevTools, ApiDownloadProxy } from './api-dev-tools';
import { ApiCmsGateway } from './cms/api-cms';
import { ApiIdentityProvider } from './api-identity-provider';
import { MetaProvider, type ApiMeta } from './api-meta';
import { ApiStudioReader } from './api-studio-reader';
import { ApiMoneyRisk } from './money-risk/api-money-risk';
import { ApiPanels } from './panels/api-panels';
import { ApiSeoGateway } from './seo/api-seo-gateway';
import { createApiUseCases } from './api-use-cases';
import { BookingFolioIndex } from './booking-refs';

export interface ApiContainerOptions {
  /** Token de la sesión actual (en runtime, la cookie de la petición; en pruebas, uno falso). */
  readonly tokenProvider: TokenProvider;
  /** IP del visitante de la petición actual (en runtime, de las cabeceras del proxy). Sin ella no se reenvía. */
  readonly clientIpProvider?: ClientIpProvider;
  /** Para pruebas. Por omisión, el `fetch` global. */
  readonly fetch?: typeof fetch;
  readonly logger?: Logger;
  /** Para pruebas: reloj en milisegundos de la caché de `/meta`. */
  readonly now?: () => number;
}

export interface ApiContainer {
  /**
   * El contenedor con las reglas y los textos vigentes de `GET /meta` (en memoria ~5 min, así que casi nunca
   * cuesta una llamada). Los lectores y adaptadores son los mismos entre llamadas.
   */
  get(): Promise<AppContainer>;
}

/** Los datos de `/meta` mandan sobre la configuración local del front (la API es la fuente de verdad). */
function configWith(config: AppConfig, meta: ApiMeta): AppConfig {
  return {
    ...config,
    env: {
      ...config.env,
      TERMS_VERSION: meta.termsVersion,
      PRIVACY_VERSION: meta.privacyVersion,
      SUPPORT_EMAIL: meta.supportEmail,
      ...(meta.whatsappNumber ? { WHATSAPP_NUMBER: meta.whatsappNumber } : {}),
    },
  };
}

/**
 * Raíz de composición del contenedor HTTP: arma los adaptadores que hablan con la API de Laravel y cumplen los puertos
 * de `src/application`, de modo que la capa web no conoce el transporte.
 */
export function createApiContainer(config: AppConfig, options: ApiContainerOptions): ApiContainer {
  const logger = options.logger ?? new ConsoleLogger();
  const clock = new SystemClock();
  const internalKey = config.env.INTERNAL_API_KEY;
  const client = new ApiClient({
    baseUrl: config.apiUrl,
    tokenProvider: options.tokenProvider,
    ...(options.clientIpProvider && internalKey
      ? { clientIp: { provider: options.clientIpProvider, internalKey } }
      : {}),
    ...(options.fetch ? { fetch: options.fetch } : {}),
  });
  const folios = new BookingFolioIndex();

  const meta = new MetaProvider({
    client,
    allowFallback: !config.isProduction,
    fallback: {
      termsVersion: config.env.TERMS_VERSION,
      privacyVersion: config.env.PRIVACY_VERSION,
      supportEmail: config.env.SUPPORT_EMAIL,
      whatsappNumber: config.env.WHATSAPP_NUMBER ?? null,
      mediaBaseUrl: `${config.apiUrl}/storage/ally-media`,
    },
    logger,
    ...(options.now ? { now: options.now } : {}),
  });

  const stable = {
    useCases: createApiUseCases(client, folios),
    catalog: new ApiCatalogReader(client),
    queries: new ApiBookingQueries(client, folios, options.now),
    admin: new ApiAdminReader(client),
    studio: new ApiStudioReader(client),
    panels: new ApiPanels(client),
    moneyRisk: new ApiMoneyRisk(client),
    operations: new ApiBookingOperations(client),
    cms: new ApiCmsGateway(client),
    seo: new ApiSeoGateway(client, {
      baseUrl: config.apiUrl,
      internalKey: config.env.INTERNAL_API_KEY ?? null,
      ...(options.fetch ? { fetch: options.fetch } : {}),
    }),
    downloads: new ApiDownloadProxy(client),
    clock,
    logger,
    checkDatabase: async () => {
      const health = await client.read<{ status?: string }>('/health', { auth: 'none' });
      if (health?.status !== 'ok') throw new ApiError('server', 'GET /health: la API no está sana');
    },
    identityFor: (cookies) =>
      new ApiIdentityProvider(client, cookies, { secure: config.isProduction, logger }),
    // Fuera de producción se ofrecen las herramientas de desarrollo; la API decide si existen (404 si no).
    dev: config.isProduction ? null : new ApiDevTools(client, folios),
  } satisfies Omit<AppContainer, 'config' | 'rules' | 'mediaBaseUrl'>;

  let last: { readonly meta: ApiMeta; readonly container: AppContainer } | null = null;

  return {
    async get() {
      const current = await meta.get();
      setMediaBaseUrl(current.mediaBaseUrl);
      if (last?.meta === current) return last.container;
      const container: AppContainer = {
        ...stable,
        config: configWith(config, current),
        rules: current.rules,
        mediaBaseUrl: current.mediaBaseUrl,
      };
      last = { meta: current, container };
      return container;
    },
  };
}
