import type { Locale, LocalizedText } from '@/domain/shared/types';
import type { ResolvedSeo } from './seo';

/**
 * Modelos de lectura del CMS (páginas del builder, versiones, globales y medios). Son la forma JSON del contrato de
 * docs/API-CMS.md §1.3: las fechas viajan como cadenas ISO‑8601 (el contenido es JSON de punta a punta y pasa tal cual a
 * los componentes de cliente del editor).
 */

/**
 * Etiquetas de la caché de datos del front (API-CMS §6): las lecturas públicas las llevan y la API las nombra al avisar a
 * `POST /api/revalidate`. Cambiarlas es cambiar el contrato con la API.
 */
export const CMS_TAGS = {
  all: 'cms',
  sitemap: 'cms:sitemap',
  globals: 'cms:globals',
  /** `cms:path:es:/nosotros` (ruta sin prefijo de idioma; la portada es `/`). */
  path: (locale: Locale, path: string): string => `cms:path:${locale}:${path}`,
  globalsOf: (locale: Locale): string => `cms:globals:${locale}`,
} as const;

/** Vida máxima de lo público en la caché de datos (igual al `max-age` de la API): acota el desfase si un aviso se pierde. */
export const CMS_CACHE_SECONDS = 60;

export type CmsPageStatus = 'draft' | 'published' | 'scheduled' | 'archived';
export const CMS_PAGE_STATUSES = [
  'draft',
  'published',
  'scheduled',
  'archived',
] as const satisfies readonly CmsPageStatus[];

/** Marco de la página (y su plantilla SEO): `home` es la portada; `legal`, los textos legales. */
export type CmsTemplate = 'default' | 'landing' | 'legal' | 'home';
export const CMS_TEMPLATES = [
  'default',
  'landing',
  'legal',
  'home',
] as const satisfies readonly CmsTemplate[];

export type CmsVersionKind = 'autosave' | 'draft' | 'published';

/** Cualquier valor JSON (las props de los bloques). */
export type JsonValue =
  string | number | boolean | null | readonly JsonValue[] | { readonly [key: string]: JsonValue };

/** Un bloque del contenido: `Data.content[]` de Puck. */
export interface CmsBlockData {
  readonly type: string;
  readonly props: { readonly id: string; readonly [key: string]: JsonValue | undefined };
}

/** `Data` de Puck tal como se guarda (sin slots: el catálogo es una lista plana de secciones). */
export interface CmsPuckData {
  readonly root: {
    readonly props?: { readonly title?: string; readonly [key: string]: JsonValue | undefined };
  };
  readonly content: readonly CmsBlockData[];
  readonly zones?: Readonly<Record<string, readonly CmsBlockData[]>>;
}

/** Sobre del contenido de una versión (API-CMS §1.2). */
export interface CmsContent {
  readonly schema: number;
  readonly puck: CmsPuckData;
  readonly editor: { readonly puck: string };
}

export interface CmsTranslation {
  readonly pageId: string;
  readonly locale: Locale;
  readonly path: string;
  readonly status: CmsPageStatus;
  readonly title: string;
}

export interface CmsPage {
  readonly id: string;
  readonly translationGroupId: string;
  readonly locale: Locale;
  /** Ruta sin prefijo de idioma (`/`, `/nosotros`). */
  readonly path: string;
  /** Ruta pública con prefijo (`/es/nosotros`). */
  readonly publicPath: string;
  readonly template: CmsTemplate;
  readonly title: string;
  readonly status: CmsPageStatus;
  /** Portada y legales: no se archivan ni cambian de ruta. */
  readonly isSystem: boolean;
  readonly parentId: string | null;
  readonly publishedVersionId: string | null;
  readonly draftVersionId: string | null;
  readonly scheduledVersionId: string | null;
  readonly publishAt: string | null;
  readonly unpublishAt: string | null;
  readonly publishedAt: string | null;
  readonly createdBy: string | null;
  readonly updatedBy: string | null;
  readonly createdAt: string;
  readonly updatedAt: string;
}

export interface CmsPageRow extends CmsPage {
  readonly latestVersionNo: number;
  readonly hasUnpublishedChanges: boolean;
  readonly seo: { readonly scoreSeo: number | null; readonly scoreReadability: number | null };
  readonly translations: readonly CmsTranslation[];
}

export interface CmsVersionSummary {
  readonly id: string;
  readonly versionNo: number;
  readonly kind: CmsVersionKind;
  readonly contentSha1: string;
  readonly wordCount: number;
  readonly note: string | null;
  readonly createdBy: string | null;
  readonly createdAt: string;
}

export interface CmsPageVersion extends CmsVersionSummary {
  readonly content: CmsContent;
  readonly contentSchema: number;
}

/** Detalle de una página para el editor (`GET /admin/cms/pages/{id}`). */
export interface CmsPageDetail {
  readonly page: CmsPageRow;
  /** La versión más reciente (la de trabajo). */
  readonly draft: CmsPageVersion | null;
  readonly published: CmsPageVersion | null;
  readonly scheduled: CmsPageVersion | null;
  readonly translations: readonly CmsTranslation[];
}

export interface CmsPageQuery {
  readonly q?: string;
  readonly status?: CmsPageStatus;
  readonly locale?: Locale;
  readonly template?: CmsTemplate;
  /** `updatedAt`, `title`, `path` o `publishedAt`. */
  readonly sort?: string;
  readonly dir?: 'asc' | 'desc';
  readonly page?: number;
  readonly perPage?: number;
}

export interface CmsList<T> {
  readonly items: readonly T[];
  readonly total: number;
}

/** Medio tal como lo usa el contenido público (`resolve` → `page.media`). */
export interface CmsMediaVariant {
  readonly width: number;
  readonly height: number;
  readonly format: string;
  /** Ruta relativa al disco público. */
  readonly path: string;
  readonly sizeBytes: number;
}

export interface CmsMediaRef {
  readonly id: string;
  readonly path: string;
  readonly mime: string;
  readonly width: number | null;
  readonly height: number | null;
  readonly alt: string | null;
  readonly caption: string | null;
  /** Punto focal 0–100. */
  readonly focalX: number | null;
  readonly focalY: number | null;
  readonly dominantColor: string | null;
  readonly variants: readonly CmsMediaVariant[];
}

/** Página publicada (o la versión de vista previa) lista para pintar. */
export interface CmsResolvedPage {
  readonly id: string;
  readonly locale: Locale;
  readonly path: string;
  readonly template: CmsTemplate;
  readonly title: string;
  readonly status: CmsPageStatus;
  readonly versionNo: number;
  readonly content: CmsContent;
  readonly seo: ResolvedSeo;
  /** Traducciones publicadas, incluida la propia. */
  readonly alternates: readonly { readonly locale: Locale; readonly path: string }[];
  /** Inicio › madres publicadas › la página (rutas sin prefijo de idioma). */
  readonly breadcrumbs: readonly { readonly name: string; readonly path: string }[];
  readonly media: Readonly<Record<string, CmsMediaRef>>;
  readonly publishedAt: string | null;
  readonly updatedAt: string;
}

/** Resultado de resolver una ruta pública. */
export type CmsResolution =
  | { readonly kind: 'page'; readonly page: CmsResolvedPage }
  /** `to` vacío con 410/451 (contenido retirado). */
  | { readonly kind: 'redirect'; readonly to: string; readonly status: number }
  | { readonly kind: 'not_found' };

// ---- Medios (panel) -------------------------------------------------------------------------------------------------

export type CmsMediaKind = 'image' | 'pdf';

export interface CmsMediaAsset {
  readonly id: string;
  readonly folderId: string | null;
  readonly disk: string;
  readonly path: string;
  readonly originalName: string;
  readonly mime: string;
  readonly kind: CmsMediaKind;
  readonly sizeBytes: number;
  readonly width: number | null;
  readonly height: number | null;
  readonly sha256: string;
  readonly alt: LocalizedText;
  readonly title: LocalizedText;
  readonly caption: LocalizedText;
  readonly focalX: number | null;
  readonly focalY: number | null;
  readonly variants: readonly CmsMediaVariant[];
  readonly dominantColor: string | null;
  readonly uploadedBy: string | null;
  readonly createdAt: string;
  readonly updatedAt: string;
  readonly usageCount: number;
}

export interface CmsMediaFolder {
  readonly id: string;
  readonly parentId: string | null;
  readonly name: string;
  readonly assetCount: number;
  readonly childCount: number;
  readonly createdAt: string;
  readonly updatedAt: string;
}

export interface CmsMediaUsage {
  readonly entityType: string;
  readonly entityId: string;
  readonly label: string;
}

export interface CmsMediaQuery {
  readonly q?: string;
  /** Id de la carpeta o `root` (sin carpeta). Sin valor: todas. */
  readonly folderId?: string;
  readonly type?: CmsMediaKind;
  /** `createdAt`, `name` o `size`. */
  readonly sort?: string;
  readonly dir?: 'asc' | 'desc';
  readonly page?: number;
  readonly perPage?: number;
}

// ---- Globales -------------------------------------------------------------------------------------------------------

export type CmsGlobalKey = 'header' | 'footer' | 'announcement' | 'contact';
export const CMS_GLOBAL_KEYS = [
  'header',
  'footer',
  'announcement',
  'contact',
] as const satisfies readonly CmsGlobalKey[];

/** Globales publicados de un idioma (`null` = nunca publicado). La forma de cada uno la valida la web con zod. */
export type CmsPublicGlobals = Readonly<Record<CmsGlobalKey, unknown>>;

/** Estado de un global en el panel. */
export interface CmsGlobalState {
  readonly key: CmsGlobalKey;
  readonly locale: Locale;
  readonly draft: unknown;
  readonly published: unknown;
  readonly hasUnpublishedChanges: boolean;
  readonly publishedAt: string | null;
  readonly updatedBy: string | null;
  readonly updatedAt: string | null;
}

// ---- Resultados de las operaciones ----------------------------------------------------------------------------------

export interface CmsSaveDraftResult {
  readonly versionNo: number;
  readonly contentSha1: string;
  /** `false` si el contenido era idéntico al último (no se creó versión). */
  readonly created: boolean;
}

export interface CmsPublishResult {
  readonly status: CmsPageStatus;
  readonly versionNo: number;
  readonly publishedAt: string | null;
  readonly publishAt: string | null;
  readonly unpublishAt: string | null;
}

export interface CmsPreviewToken {
  /** `{FRONTEND_URL}/api/draft?token=…` */
  readonly url: string;
  readonly token: string;
  /** Ruta pública con prefijo de idioma. */
  readonly path: string;
  readonly expiresAt: string;
}
