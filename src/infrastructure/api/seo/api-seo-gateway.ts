import type { NotFoundReportInput, ResolveEntityQuery, SeoGateway } from '@/application/ports/seo';
import type { ResolvedSeo } from '@/application/read-models/seo';
import type {
  KeyphraseUsage,
  LinkSuggestion,
  NotFoundEntry,
  NotFoundQuery,
  NotFoundStatus,
  Paged,
  PublicMediaRef,
  PublicSeoSettings,
  Redirect,
  RedirectImportReport,
  RedirectInput,
  RedirectQuery,
  RedirectTrace,
  SeoAudit,
  SeoEntityType,
  SeoIndexEntry,
  SeoMediaInfo,
  SeoMeta,
  SeoMetaChanges,
  SeoPageContext,
  SeoSettings,
  SeoSettingsChanges,
  SeoTemplate,
  SeoTemplateInput,
  SitemapPage,
} from '@/application/read-models/seo-admin';
import type { UploadedFile } from '@/application/uploads';
import type { Result } from '@/domain/shared/result';
import type { Locale } from '@/domain/shared/types';
import { mapResult, type ApiClient } from '../api-client';
import { toDate, toDateOrNull } from '../revive';

const enc = encodeURIComponent;

/** Vida de las lecturas públicas en la caché de datos de Next (igual que el `max-age` de la API). */
const PUBLIC_REVALIDATE_S = 300;
/**
 * Vida de los ajustes públicos en memoria: solo junta las lecturas de una misma ráfaga (se leen en cada página por las
 * verificaciones del `<head>`); la caché larga es la de datos de Next, que se invalida con `seo:settings`.
 */
const SETTINGS_TTL_MS = 10_000;
/** Las lecturas públicas para metadatos no deben retrasar la página. */
const PUBLIC_TIMEOUT_MS = 2_500;
/** El reporte de 404 es de mejor esfuerzo. */
const NOT_FOUND_TIMEOUT_MS = 1_500;

export interface ApiSeoGatewayOptions {
  /** Base de la API sin `/api/v1` (para el reporte de 404, que va con su propia cabecera de servicio). */
  readonly baseUrl: string;
  /** `INTERNAL_API_KEY`: sin ella no se reportan 404. */
  readonly internalKey: string | null;
  readonly fetch?: typeof fetch;
  readonly now?: () => number;
}

// ---- Reconstrucción (JSON → modelos de lectura) -----------------------------------------------------------------

type Raw = Record<string, unknown>;

const reviveMeta = (raw: Raw): SeoMeta => ({
  ...(raw as unknown as SeoMeta),
  relatedKeyphrases: (raw['relatedKeyphrases'] as string[] | null) ?? [],
  schemaOverrides: (raw['schemaOverrides'] as Record<string, unknown> | null) ?? {},
  analyzedAt: toDateOrNull(raw['analyzedAt'], 'analyzedAt'),
  updatedAt: toDateOrNull(raw['updatedAt'], 'updatedAt'),
});

const reviveTemplate = (raw: Raw): SeoTemplate => ({
  ...(raw as unknown as SeoTemplate),
  updatedAt: toDateOrNull(raw['updatedAt'], 'updatedAt'),
});

const reviveRedirect = (raw: Raw): Redirect => ({
  ...(raw as unknown as Redirect),
  lastHitAt: toDateOrNull(raw['lastHitAt'], 'lastHitAt'),
  createdAt: toDate(raw['createdAt'], 'createdAt'),
  updatedAt: toDate(raw['updatedAt'], 'updatedAt'),
});

const reviveNotFound = (raw: Raw): NotFoundEntry => ({
  ...(raw as unknown as NotFoundEntry),
  // La API usa un id numérico autoincremental para los 404.
  id: String(raw['id']),
  firstSeenAt: toDate(raw['firstSeenAt'], 'firstSeenAt'),
  lastSeenAt: toDate(raw['lastSeenAt'], 'lastSeenAt'),
});

const reviveMediaRef = (raw: unknown): PublicMediaRef | null => {
  if (!raw || typeof raw !== 'object') return null;
  const media = raw as Raw;
  return {
    id: String(media['id']),
    path: String(media['path']),
    width: (media['width'] as number | null) ?? null,
    height: (media['height'] as number | null) ?? null,
    alt: (media['alt'] as string | null) ?? null,
    variants: ((media['variants'] as Raw[] | null) ?? []).map((variant) => ({
      width: Number(variant['width']),
      path: String(variant['path']),
    })),
  };
};

const revivePublicSettings = (raw: Raw): PublicSeoSettings => {
  const organization = (raw['organization'] as Raw | null) ?? {};
  return {
    siteName: String(raw['siteName'] ?? ''),
    separator: String(raw['separator'] ?? '·'),
    defaultOgImage: reviveMediaRef(raw['defaultOgImage']),
    organization: {
      name: String(organization['name'] ?? ''),
      legalName: String(organization['legalName'] ?? ''),
      url: String(organization['url'] ?? ''),
      sameAs: (organization['sameAs'] as string[] | null) ?? [],
      email: String(organization['email'] ?? ''),
      phone: String(organization['phone'] ?? ''),
      logo: reviveMediaRef(organization['logo']),
    },
    robotsTxt: String(raw['robotsTxt'] ?? ''),
    llmsTxt: String(raw['llmsTxt'] ?? ''),
    verification: (raw['verification'] as Record<string, string> | null) ?? {},
  };
};

const reviveAudit = (raw: Raw): SeoAudit => ({
  ...(raw as unknown as SeoAudit),
  generatedAt: toDate(raw['generatedAt'], 'generatedAt'),
});

const revivePaged = <T>(raw: unknown, revive: (item: Raw) => T): Paged<T> => {
  const page = raw as { items?: Raw[]; total?: number };
  return { items: (page.items ?? []).map(revive), total: Number(page.total ?? 0) };
};

/**
 * Módulo SEO vía la API de Laravel (docs/API-CMS.md §2 y §5). Lo público usa la caché de datos de Next con las
 * etiquetas de §6 (`seo`, `seo:settings`, `seo:{tipo}:{id}`, `cms:sitemap`); lo del panel va con la sesión y sin
 * caché. La API vuelve a autorizar cada llamada.
 */
export class ApiSeoGateway implements SeoGateway {
  private readonly fetchImpl: typeof fetch;
  private readonly now: () => number;
  private readonly base: string;
  private settingsCache: {
    readonly at: number;
    readonly value: Promise<PublicSeoSettings>;
  } | null = null;

  constructor(
    private readonly client: ApiClient,
    private readonly options: ApiSeoGatewayOptions,
  ) {
    this.fetchImpl = options.fetch ?? ((input, init) => fetch(input, init));
    this.now = options.now ?? Date.now;
    this.base = options.baseUrl.replace(/\/+$/, '').replace(/\/api\/v1$/, '');
  }

  // ---- Público ---------------------------------------------------------------------------------------------------

  async resolveEntity(query: ResolveEntityQuery): Promise<ResolvedSeo | null> {
    // La API avisa los cambios con `seo:{tipo}:{id}`: solo se guarda en la caché de datos si se conoce el id (ocasiones y
    // listado lo tienen en la clave; zonas y aliados, si quien llama lo pasa). Sin id, siempre fresco.
    const id =
      query.entityId ??
      (query.entityType === 'occasion' || query.entityType === 'listing' ? query.slug : null);
    return this.client.readOrNull<ResolvedSeo>('/seo/resolve', {
      auth: 'none',
      timeoutMs: PUBLIC_TIMEOUT_MS,
      ...(id
        ? {
            cache: {
              tags: ['seo', `seo:${query.entityType}`, `seo:${query.entityType}:${id}`],
              revalidate: PUBLIC_REVALIDATE_S,
            },
          }
        : {}),
      query: {
        entityType: query.entityType,
        slug: query.slug,
        locale: query.locale,
        allyType: query.allyType,
      },
    });
  }

  publicSettings(): Promise<PublicSeoSettings> {
    const cached = this.settingsCache;
    if (cached && this.now() - cached.at < SETTINGS_TTL_MS) return cached.value;
    const value = this.client
      .read<Raw>('/seo/settings', {
        auth: 'none',
        timeoutMs: PUBLIC_TIMEOUT_MS,
        cache: { tags: ['seo', 'seo:settings'], revalidate: PUBLIC_REVALIDATE_S },
      })
      .then(revivePublicSettings);
    this.settingsCache = { at: this.now(), value };
    // Un fallo no se conserva: la siguiente lectura lo reintenta.
    value.catch(() => {
      if (this.settingsCache?.value === value) this.settingsCache = null;
    });
    return value;
  }

  async sitemapPages(): Promise<readonly SitemapPage[]> {
    const data = await this.client.read<Raw[]>('/cms/pages/index', {
      auth: 'none',
      cache: { tags: ['cms:sitemap'], revalidate: PUBLIC_REVALIDATE_S },
    });
    return data.map((page) => ({
      locale: page['locale'] as Locale,
      path: String(page['path']),
      alternates: (page['alternates'] as SitemapPage['alternates'] | null) ?? [],
      updatedAt: toDateOrNull(page['updatedAt'], 'updatedAt'),
    }));
  }

  async entityIndex(): Promise<readonly SeoIndexEntry[]> {
    const data = await this.client.read<{ items?: Raw[] }>('/seo/index', {
      auth: 'none',
      timeoutMs: PUBLIC_TIMEOUT_MS,
      cache: { tags: ['seo', 'cms:sitemap'], revalidate: PUBLIC_REVALIDATE_S },
    });
    return (data.items ?? []).map((item) => {
      const paths = (item['paths'] as Partial<Record<Locale, string | null>> | null) ?? {};
      const sitemap = (item['sitemap'] as Partial<Record<Locale, boolean>> | null) ?? {};
      return {
        entityType: item['entityType'] as SeoIndexEntry['entityType'],
        entityId: String(item['entityId']),
        slug: String(item['slug']),
        allyType: typeof item['allyType'] === 'string' ? item['allyType'] : null,
        paths: { es: paths.es ?? '/', en: paths.en ?? '/' },
        // Ante un dato que falte, se incluye (igual que si la API no contestara).
        sitemap: { es: sitemap.es !== false, en: sitemap.en !== false },
        updatedAt: toDateOrNull(item['updatedAt'], 'updatedAt'),
      };
    });
  }

  async reportNotFound(report: NotFoundReportInput): Promise<void> {
    if (!this.options.internalKey) return;
    try {
      await this.fetchImpl(`${this.base}/api/v1/cms/not-found`, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Internal-Key': this.options.internalKey,
        },
        body: JSON.stringify({
          path: report.path,
          ...(report.locale ? { locale: report.locale } : {}),
          ...(report.referrer ? { referrer: report.referrer.slice(0, 500) } : {}),
        }),
        cache: 'no-store',
        signal: AbortSignal.timeout(NOT_FOUND_TIMEOUT_MS),
      });
    } catch {
      // Mejor esfuerzo: un monitor caído nunca afecta a la página.
    }
  }

  // ---- Metadatos -------------------------------------------------------------------------------------------------

  async getMeta(
    entityType: SeoEntityType,
    entityId: string,
    locale: Locale,
  ): Promise<SeoMeta | null> {
    const data = await this.client.readOrNull<Raw>(
      `/admin/seo/meta/${enc(entityType)}/${enc(entityId)}`,
      { query: { locale } },
    );
    return data ? reviveMeta(data) : null;
  }

  async saveMeta(
    entityType: SeoEntityType,
    entityId: string,
    locale: Locale,
    changes: SeoMetaChanges,
  ): Promise<Result<SeoMeta>> {
    const result = await this.client.request<Raw>(
      'PUT',
      `/admin/seo/meta/${enc(entityType)}/${enc(entityId)}`,
      { query: { locale }, json: changes },
    );
    return mapResult(result, reviveMeta);
  }

  async keyphraseUsage(
    keyphrase: string,
    locale: Locale,
    exclude: { readonly entityType: SeoEntityType; readonly entityId: string },
  ): Promise<readonly KeyphraseUsage[]> {
    const data = await this.client.read<{ usedBy: KeyphraseUsage[] }>(
      '/admin/seo/keyphrase/check',
      {
        query: {
          keyphrase,
          locale,
          excludeEntityType: exclude.entityType,
          excludeEntityId: exclude.entityId,
        },
      },
    );
    return data.usedBy ?? [];
  }

  suggestLinks(q: string, locale: Locale, limit = 8): Promise<readonly LinkSuggestion[]> {
    return this.client.read<LinkSuggestion[]>('/admin/seo/links/suggest', {
      query: { q, locale, limit },
    });
  }

  async audit(): Promise<SeoAudit> {
    return reviveAudit(await this.client.read<Raw>('/admin/seo/audit', { timeoutMs: 30_000 }));
  }

  async pageContext(pageId: string): Promise<SeoPageContext | null> {
    const data = await this.client.readOrNull<{ page: Raw; translations?: Raw[] }>(
      `/admin/cms/pages/${enc(pageId)}`,
    );
    if (!data) return null;
    const page = data.page;
    const translations = (
      data.translations ??
      (page['translations'] as Raw[] | undefined) ??
      []
    ).map((t) => ({
      pageId: String(t['pageId']),
      locale: t['locale'] as Locale,
      path: String(t['path']),
      status: String(t['status']),
    }));
    return {
      id: String(page['id']),
      locale: page['locale'] as Locale,
      title: String(page['title'] ?? ''),
      path: String(page['path'] ?? '/'),
      publicPath: String(page['publicPath'] ?? ''),
      status: String(page['status'] ?? 'draft'),
      translations,
    };
  }

  async mediaInfo(mediaId: string): Promise<SeoMediaInfo | null> {
    const data = await this.client.readOrNull<Raw>(`/admin/media/${enc(mediaId)}`);
    if (!data) return null;
    const variants = ((data['variants'] as Raw[] | null) ?? []).map((v) => ({
      width: Number(v['width']),
      path: String(v['path']),
    }));
    // Derivado más chico de al menos 1200 px (como la API para Open Graph); si no hay, el original.
    const preferred = variants.filter((v) => v.width >= 1200).sort((a, b) => a.width - b.width)[0];
    return {
      id: String(data['id']),
      path: preferred?.path ?? String(data['path']),
      width: (data['width'] as number | null) ?? null,
      height: (data['height'] as number | null) ?? null,
      sizeBytes: Number(data['sizeBytes'] ?? 0),
      mime: String(data['mime'] ?? ''),
    };
  }

  // ---- Plantillas y ajustes --------------------------------------------------------------------------------------

  async templates(): Promise<Result<readonly SeoTemplate[]>> {
    const result = await this.client.request<Raw[]>('GET', '/admin/seo/templates');
    return mapResult(result, (list) => list.map(reviveTemplate));
  }

  async saveTemplates(
    templates: readonly SeoTemplateInput[],
  ): Promise<Result<readonly SeoTemplate[]>> {
    const result = await this.client.request<Raw[]>('PUT', '/admin/seo/templates', {
      json: { templates },
    });
    return mapResult(result, (list) => list.map(reviveTemplate));
  }

  async settings(): Promise<Result<SeoSettings>> {
    return this.client.request<SeoSettings>('GET', '/admin/seo/settings');
  }

  async saveSettings(changes: SeoSettingsChanges): Promise<Result<SeoSettings>> {
    const result = await this.client.request<SeoSettings>('PUT', '/admin/seo/settings', {
      json: changes,
    });
    if (result.ok) this.settingsCache = null;
    return result;
  }

  // ---- Redirecciones ---------------------------------------------------------------------------------------------

  async listRedirects(query: RedirectQuery): Promise<Paged<Redirect>> {
    const data = await this.client.read<unknown>('/admin/redirects', {
      query: {
        q: query.q?.trim() || undefined,
        origin: query.origin,
        active: query.active === undefined ? undefined : query.active ? 1 : 0,
        page: query.page,
        perPage: query.perPage,
      },
    });
    return revivePaged(data, reviveRedirect);
  }

  createRedirect(input: RedirectInput): Promise<Result<{ readonly id: string }>> {
    return this.client.request<{ id: string }>('POST', '/admin/redirects', { json: input });
  }

  async updateRedirect(id: string, changes: Partial<RedirectInput>): Promise<Result<null>> {
    return this.client.request<null>('PATCH', `/admin/redirects/${enc(id)}`, { json: changes });
  }

  deleteRedirect(id: string): Promise<Result<null>> {
    return this.client.request<null>('DELETE', `/admin/redirects/${enc(id)}`);
  }

  importRedirects(file: UploadedFile): Promise<Result<RedirectImportReport>> {
    return this.client.request<RedirectImportReport>('POST', '/admin/redirects/import', {
      multipart: { files: { file } },
    });
  }

  exportRedirects(): Promise<Response> {
    return this.client.raw('GET', '/admin/redirects/export', { timeoutMs: 60_000 });
  }

  testRedirect(path: string, locale?: Locale): Promise<Result<RedirectTrace>> {
    return this.client.request<RedirectTrace>('POST', '/admin/redirects/test', {
      json: { path, ...(locale ? { locale } : {}) },
    });
  }

  // ---- 404 -------------------------------------------------------------------------------------------------------

  async listNotFound(query: NotFoundQuery): Promise<Paged<NotFoundEntry>> {
    const data = await this.client.read<unknown>('/admin/seo/not-found', {
      query: {
        q: query.q?.trim() || undefined,
        status: query.status,
        sort: query.sort,
        page: query.page,
        perPage: query.perPage,
      },
    });
    return revivePaged(data, reviveNotFound);
  }

  setNotFoundStatus(
    id: string,
    status: Exclude<NotFoundStatus, 'redirected'>,
  ): Promise<Result<null>> {
    return this.client.request<null>('PATCH', `/admin/seo/not-found/${enc(id)}`, {
      json: { status },
    });
  }

  redirectNotFound(
    id: string,
    target: string,
    statusCode?: number,
  ): Promise<Result<{ readonly redirectId: string }>> {
    return this.client.request<{ redirectId: string }>(
      'POST',
      `/admin/seo/not-found/${enc(id)}/redirect`,
      { json: { target, ...(statusCode ? { statusCode } : {}) } },
    );
  }
}
