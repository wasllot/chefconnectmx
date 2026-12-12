import type { Locale } from '@/domain/shared/types';
import type { RedirectMatchType } from '@/domain/seo/redirects';
import type { RobotsAdvanced } from './seo';

/**
 * Modelos de lectura del módulo SEO para el panel (docs/API-CMS.md §1.3 y §5): metadatos por entidad, plantillas,
 * ajustes, auditoría, redirecciones y monitor de 404. Las fechas llegan como `Date`.
 */

export const SEO_ENTITY_TYPES = ['page', 'ally', 'zone', 'occasion', 'listing'] as const;
export type SeoEntityType = (typeof SEO_ENTITY_TYPES)[number];

/** Entidades del catálogo con SEO editable desde el panel SEO (las páginas se editan en el builder). */
export const CATALOG_ENTITY_TYPES = ['ally', 'zone', 'occasion', 'listing'] as const;
export type CatalogEntityType = (typeof CATALOG_ENTITY_TYPES)[number];

export const SCHEMA_TYPES = [
  'WebPage',
  'AboutPage',
  'ContactPage',
  'FAQPage',
  'CollectionPage',
  'ItemList',
  'Service',
  'Person',
  'Article',
  'Organization',
] as const;
export type SchemaType = (typeof SCHEMA_TYPES)[number];

export const TWITTER_CARDS = ['summary', 'summary_large_image'] as const;
export type TwitterCard = (typeof TWITTER_CARDS)[number];

/** `seo_meta` de una página o entidad e idioma. Los textos `null` usan la plantilla (admiten variables). */
export interface SeoMeta {
  readonly entityType: SeoEntityType;
  readonly entityId: string;
  readonly locale: Locale;
  /** `false` = aún no se guardó nada (valores por defecto). */
  readonly exists: boolean;
  readonly seoTitle: string | null;
  readonly metaDescription: string | null;
  readonly focusKeyphrase: string | null;
  readonly relatedKeyphrases: readonly string[];
  readonly canonicalUrl: string | null;
  readonly robotsIndex: boolean;
  readonly robotsFollow: boolean;
  readonly robotsAdvanced: RobotsAdvanced;
  readonly ogTitle: string | null;
  readonly ogDescription: string | null;
  readonly ogImageMediaId: string | null;
  readonly twitterCard: TwitterCard;
  readonly schemaType: string | null;
  readonly schemaOverrides: Readonly<Record<string, unknown>>;
  readonly breadcrumbTitle: string | null;
  readonly cornerstone: boolean;
  readonly sitemapInclude: boolean;
  readonly scoreSeo: number | null;
  readonly scoreReadability: number | null;
  readonly analysisSnapshot: Readonly<Record<string, unknown>> | null;
  readonly analyzedAt: Date | null;
  readonly updatedBy: string | null;
  readonly updatedAt: Date | null;
}

/** Campos editables de `seo_meta` (solo cambian los enviados). */
export type SeoMetaChanges = Partial<
  Pick<
    SeoMeta,
    | 'seoTitle'
    | 'metaDescription'
    | 'focusKeyphrase'
    | 'relatedKeyphrases'
    | 'canonicalUrl'
    | 'robotsIndex'
    | 'robotsFollow'
    | 'robotsAdvanced'
    | 'ogTitle'
    | 'ogDescription'
    | 'ogImageMediaId'
    | 'twitterCard'
    | 'schemaType'
    | 'schemaOverrides'
    | 'breadcrumbTitle'
    | 'cornerstone'
    | 'sitemapInclude'
    | 'scoreSeo'
    | 'scoreReadability'
    | 'analysisSnapshot'
  >
>;

export interface SeoTemplate {
  readonly entityType: SeoEntityType;
  readonly locale: Locale;
  readonly titleTpl: string;
  readonly descriptionTpl: string | null;
  readonly ogTitleTpl: string | null;
  readonly ogDescriptionTpl: string | null;
  readonly robotsDefault: { readonly index: boolean; readonly follow: boolean };
  readonly schemaType: string;
  /** De fábrica (nunca guardada). */
  readonly isDefault: boolean;
  readonly updatedAt: Date | null;
}

export interface SeoTemplateInput {
  readonly entityType: SeoEntityType;
  readonly locale: Locale;
  readonly titleTpl: string;
  readonly descriptionTpl?: string | null;
  readonly ogTitleTpl?: string | null;
  readonly ogDescriptionTpl?: string | null;
  readonly robotsDefault?: { readonly index: boolean; readonly follow: boolean };
  readonly schemaType?: string;
}

export interface SeoOrganization {
  readonly name: string;
  readonly legalName: string;
  readonly url: string;
  readonly logoMediaId: string | null;
  readonly sameAs: readonly string[];
  readonly email: string;
  readonly phone: string;
}

/** Ajustes SEO del sitio (panel, solo `admin`). */
export interface SeoSettings {
  readonly siteName: string;
  readonly separator: string;
  readonly defaultOgImageMediaId: string | null;
  readonly organization: SeoOrganization;
  /** Reglas propias de `robots.txt` (ver `buildRobotsTxt`). */
  readonly robotsTxt: string;
  readonly llmsTxt: string;
  /** Buscador (`google`, `bing`…) → código de verificación. */
  readonly verification: Readonly<Record<string, string>>;
}

export type SeoSettingsChanges = Partial<SeoSettings>;

/** Imagen pública (`MediaRef` de la API): ruta relativa al disco público y derivados. */
export interface PublicMediaRef {
  readonly id: string;
  readonly path: string;
  readonly width: number | null;
  readonly height: number | null;
  readonly alt: string | null;
  readonly variants: ReadonlyArray<{ readonly width: number; readonly path: string }>;
}

/** Ajustes públicos (`GET /seo/settings`): con las imágenes ya resueltas y sin ids. */
export interface PublicSeoSettings {
  readonly siteName: string;
  readonly separator: string;
  readonly defaultOgImage: PublicMediaRef | null;
  readonly organization: Omit<SeoOrganization, 'logoMediaId'> & {
    readonly logo: PublicMediaRef | null;
  };
  readonly robotsTxt: string;
  readonly llmsTxt: string;
  readonly verification: Readonly<Record<string, string>>;
}

/** Página o entidad señalada por la auditoría. */
export interface SeoAuditItem {
  readonly entityType: SeoEntityType;
  readonly entityId: string;
  readonly locale: Locale;
  readonly label: string;
  /** Ruta pública con idioma (`/es/nosotros`). */
  readonly path: string;
}

export interface SeoAuditGroup {
  readonly value: string;
  readonly items: readonly SeoAuditItem[];
}

export interface RedirectHop {
  readonly from: string;
  readonly to: string;
  readonly status: number;
}

export interface RedirectTrace {
  readonly chain: readonly RedirectHop[];
  readonly loop: boolean;
}

export interface SeoAudit {
  readonly generatedAt: Date;
  readonly totals: { readonly publishedPages: number; readonly activeRedirects: number };
  readonly missingTitle: readonly SeoAuditItem[];
  readonly missingDescription: readonly SeoAuditItem[];
  readonly duplicateTitles: readonly SeoAuditGroup[];
  readonly duplicateDescriptions: readonly SeoAuditGroup[];
  readonly noindex: readonly SeoAuditItem[];
  readonly missingTranslation: readonly SeoAuditItem[];
  readonly orphans: readonly SeoAuditItem[];
  readonly lowScores: readonly SeoAuditItem[];
  readonly redirectChains: ReadonlyArray<RedirectTrace & { readonly from: string }>;
}

export interface KeyphraseUsage {
  readonly entityType: SeoEntityType;
  readonly entityId: string;
  readonly label: string;
}

export interface LinkSuggestion {
  readonly title: string;
  /** Ruta pública con idioma. */
  readonly path: string;
  readonly type: 'page' | 'ally' | 'zone' | 'occasion';
}

export const REDIRECT_ORIGINS = ['manual', 'auto_slug_change', 'import'] as const;
export type RedirectOrigin = (typeof REDIRECT_ORIGINS)[number];

export interface Redirect {
  readonly id: string;
  readonly source: string;
  readonly matchType: RedirectMatchType;
  /** `''` con 410/451. */
  readonly target: string;
  readonly statusCode: number;
  readonly preserveQuery: boolean;
  readonly isActive: boolean;
  readonly origin: RedirectOrigin;
  readonly locale: Locale | null;
  readonly hits: number;
  readonly lastHitAt: Date | null;
  readonly note: string | null;
  readonly createdBy: string | null;
  readonly createdAt: Date;
  readonly updatedAt: Date;
}

export interface RedirectInput {
  readonly source: string;
  readonly target: string;
  readonly statusCode?: number;
  readonly matchType?: RedirectMatchType;
  readonly preserveQuery?: boolean;
  readonly isActive?: boolean;
  readonly note?: string | null;
}

export interface RedirectQuery {
  readonly q?: string;
  readonly origin?: RedirectOrigin;
  readonly active?: boolean;
  readonly page: number;
  readonly perPage: number;
}

export interface RedirectImportReport {
  readonly created: number;
  readonly skipped: number;
  readonly errors: ReadonlyArray<{ readonly line: number; readonly message: string }>;
}

export const NOT_FOUND_STATUSES = ['open', 'ignored', 'redirected'] as const;
export type NotFoundStatus = (typeof NOT_FOUND_STATUSES)[number];

export interface NotFoundEntry {
  readonly id: string;
  readonly path: string;
  readonly locale: Locale | null;
  readonly referrerHost: string | null;
  readonly hits: number;
  readonly firstSeenAt: Date;
  readonly lastSeenAt: Date;
  readonly status: NotFoundStatus;
  readonly redirectId: string | null;
}

export interface NotFoundQuery {
  readonly q?: string;
  readonly status?: NotFoundStatus;
  /** `hits`, `lastSeenAt` o `path`; con `-` = descendente. */
  readonly sort?: string;
  readonly page: number;
  readonly perPage: number;
}

export interface Paged<T> {
  readonly items: readonly T[];
  readonly total: number;
}

/** Página del builder en el índice público del sitemap (`GET /cms/pages/index`). */
export interface SitemapPage {
  readonly locale: Locale;
  /** Ruta sin idioma (`/nosotros`, `/` en la portada). */
  readonly path: string;
  readonly alternates: ReadonlyArray<{ readonly locale: Locale; readonly path: string }>;
  readonly updatedAt: Date | null;
}

/**
 * Entidad pública del catálogo en el índice SEO (`GET /seo/index`): aliado publicado, zona, ocasión o el listado, con su id
 * (etiqueta de caché `seo:{tipo}:{id}`), rutas sin idioma y si cada idioma va al sitemap (misma regla que `resolve`).
 */
export interface SeoIndexEntry {
  readonly entityType: CatalogEntityType;
  readonly entityId: string;
  readonly slug: string;
  /** Solo aliados: `chef`, `mixologist` o `sommelier`. */
  readonly allyType: string | null;
  readonly paths: Readonly<Record<Locale, string>>;
  readonly sitemap: Readonly<Record<Locale, boolean>>;
  /** Fecha real del último cambio (aliados); `null` si no se conoce. */
  readonly updatedAt: Date | null;
}

/** Lo mínimo de una página del builder para su panel SEO (`GET /admin/cms/pages/{id}`). */
export interface SeoPageContext {
  readonly id: string;
  readonly locale: Locale;
  readonly title: string;
  /** Ruta sin idioma. */
  readonly path: string;
  /** Ruta pública con idioma. */
  readonly publicPath: string;
  readonly status: string;
  readonly translations: ReadonlyArray<{
    readonly pageId: string;
    readonly locale: Locale;
    readonly path: string;
    readonly status: string;
  }>;
}

/** Imagen de la biblioteca (para las vistas previas de compartir). */
export interface SeoMediaInfo {
  readonly id: string;
  readonly path: string;
  readonly width: number | null;
  readonly height: number | null;
  readonly sizeBytes: number;
  readonly mime: string;
}
