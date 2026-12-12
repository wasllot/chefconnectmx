import type { UploadedFile } from '@/application/uploads';
import type { Locale } from '@/domain/shared/types';
import type { Result } from '@/domain/shared/result';
import type { ResolvedSeo } from '../read-models/seo';
import type {
  CatalogEntityType,
  KeyphraseUsage,
  LinkSuggestion,
  NotFoundEntry,
  NotFoundQuery,
  NotFoundStatus,
  Paged,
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
} from '../read-models/seo-admin';

/** Entidad del catálogo cuyo SEO se resuelve públicamente (`GET /seo/resolve`). */
export interface ResolveEntityQuery {
  readonly entityType: CatalogEntityType;
  /** Slug del aliado o la zona, clave de la ocasión, `allies` para el listado. */
  readonly slug: string;
  readonly locale: Locale;
  /** Solo aliados: tipo o segmento de URL (`chef`, `mixologo`…). */
  readonly allyType?: string;
  /** Id de la entidad si se conoce (para la etiqueta de caché `seo:{tipo}:{id}`). */
  readonly entityId?: string;
}

export interface NotFoundReportInput {
  readonly path: string;
  readonly locale: Locale | null;
  readonly referrer: string | null;
}

/**
 * Módulo SEO (docs/API-CMS.md §2 y §5). Si la API no responde, lo público usa los metadatos escritos en código.
 *
 * Las lecturas públicas nunca exigen sesión. Las de administración usan la sesión de la petición: la API vuelve a
 * autorizar (editor o admin; plantillas y ajustes, solo admin). Los fallos de negocio vuelven como `Result`; los
 * técnicos (red, 5xx) se lanzan.
 */
export interface SeoGateway {
  // ---- Público ---------------------------------------------------------------------------------------------------
  /** SEO resuelto de una entidad del catálogo; `null` si no existe (o no está publicada). */
  resolveEntity(query: ResolveEntityQuery): Promise<ResolvedSeo | null>;
  /** Ajustes públicos (nombre, separador, organización, robots, llms, verificaciones), con caché corta. */
  publicSettings(): Promise<PublicSeoSettings>;
  /** Páginas del builder publicadas e indexables, con sus traducciones (para el sitemap). */
  sitemapPages(): Promise<readonly SitemapPage[]>;
  /**
   * Índice de entidades del catálogo (aliados publicados, zonas, ocasiones y el listado) con rutas e inclusión en el
   * sitemap por idioma, en una sola llamada y con caché (se invalida con `seo` y `cms:sitemap`).
   */
  entityIndex(): Promise<readonly SeoIndexEntry[]>;
  /** Reporta un 404 al monitor (servicio, con `X-Internal-Key`). Nunca lanza. */
  reportNotFound(report: NotFoundReportInput): Promise<void>;

  // ---- Metadatos (editor o admin) --------------------------------------------------------------------------------
  getMeta(entityType: SeoEntityType, entityId: string, locale: Locale): Promise<SeoMeta | null>;
  saveMeta(
    entityType: SeoEntityType,
    entityId: string,
    locale: Locale,
    changes: SeoMetaChanges,
  ): Promise<Result<SeoMeta>>;
  /** Quién más usa la frase clave (comparación sin mayúsculas, acentos ni puntuación). */
  keyphraseUsage(
    keyphrase: string,
    locale: Locale,
    exclude: { readonly entityType: SeoEntityType; readonly entityId: string },
  ): Promise<readonly KeyphraseUsage[]>;
  suggestLinks(q: string, locale: Locale, limit?: number): Promise<readonly LinkSuggestion[]>;
  audit(): Promise<SeoAudit>;
  /** Título, ruta y traducciones de una página del builder (para su panel SEO). */
  pageContext(pageId: string): Promise<SeoPageContext | null>;
  /** Datos de una imagen de la biblioteca (vista previa de compartir). */
  mediaInfo(mediaId: string): Promise<SeoMediaInfo | null>;

  // ---- Plantillas y ajustes (solo admin) -------------------------------------------------------------------------
  templates(): Promise<Result<readonly SeoTemplate[]>>;
  saveTemplates(templates: readonly SeoTemplateInput[]): Promise<Result<readonly SeoTemplate[]>>;
  settings(): Promise<Result<SeoSettings>>;
  saveSettings(changes: SeoSettingsChanges): Promise<Result<SeoSettings>>;

  // ---- Redirecciones (editor o admin) ----------------------------------------------------------------------------
  listRedirects(query: RedirectQuery): Promise<Paged<Redirect>>;
  createRedirect(input: RedirectInput): Promise<Result<{ readonly id: string }>>;
  updateRedirect(id: string, changes: Partial<RedirectInput>): Promise<Result<null>>;
  deleteRedirect(id: string): Promise<Result<null>>;
  importRedirects(file: UploadedFile): Promise<Result<RedirectImportReport>>;
  /** CSV con BOM, tal cual lo entrega la API (la web lo reenvía). */
  exportRedirects(): Promise<Response>;
  testRedirect(path: string, locale?: Locale): Promise<Result<RedirectTrace>>;

  // ---- Monitor de 404 (editor o admin) ---------------------------------------------------------------------------
  listNotFound(query: NotFoundQuery): Promise<Paged<NotFoundEntry>>;
  setNotFoundStatus(
    id: string,
    status: Exclude<NotFoundStatus, 'redirected'>,
  ): Promise<Result<null>>;
  redirectNotFound(
    id: string,
    target: string,
    statusCode?: number,
  ): Promise<Result<{ readonly redirectId: string }>>;
}
