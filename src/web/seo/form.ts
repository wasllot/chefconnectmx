import type { RobotsAdvanced } from '@/application/read-models/seo';
import type { SeoMeta, SeoMetaChanges, TwitterCard } from '@/application/read-models/seo-admin';
import type { Locale } from '@/domain/shared/types';
import type { TemplateVariable, TemplateVars } from '@/domain/seo/templates';

/**
 * Modelo del formulario SEO (panel del builder y SEO de entidades): lo que viaja entre el servidor y el navegador, sin
 * fechas ni clases. Los textos vacíos significan «usar la plantilla».
 */
export interface SeoFormValues {
  readonly seoTitle: string;
  readonly metaDescription: string;
  readonly focusKeyphrase: string;
  readonly relatedKeyphrases: readonly string[];
  readonly canonicalUrl: string;
  readonly robotsIndex: boolean;
  readonly robotsFollow: boolean;
  readonly robotsAdvanced: RobotsAdvanced;
  readonly ogTitle: string;
  readonly ogDescription: string;
  readonly ogImageMediaId: string | null;
  readonly twitterCard: TwitterCard;
  readonly schemaType: string;
  /** JSON de los ajustes manuales del schema, como texto editable. */
  readonly schemaOverrides: string;
  readonly breadcrumbTitle: string;
  readonly cornerstone: boolean;
  readonly sitemapInclude: boolean;
}

export const NO_ADVANCED: RobotsAdvanced = {
  noarchive: false,
  nosnippet: false,
  noimageindex: false,
  maxSnippet: null,
  maxImagePreview: null,
  maxVideoPreview: null,
};

export function toFormValues(meta: SeoMeta): SeoFormValues {
  return {
    seoTitle: meta.seoTitle ?? '',
    metaDescription: meta.metaDescription ?? '',
    focusKeyphrase: meta.focusKeyphrase ?? '',
    relatedKeyphrases: [...meta.relatedKeyphrases],
    canonicalUrl: meta.canonicalUrl ?? '',
    robotsIndex: meta.robotsIndex,
    robotsFollow: meta.robotsFollow,
    robotsAdvanced: { ...NO_ADVANCED, ...meta.robotsAdvanced },
    ogTitle: meta.ogTitle ?? '',
    ogDescription: meta.ogDescription ?? '',
    ogImageMediaId: meta.ogImageMediaId,
    twitterCard: meta.twitterCard,
    schemaType: meta.schemaType ?? '',
    schemaOverrides:
      Object.keys(meta.schemaOverrides).length > 0
        ? JSON.stringify(meta.schemaOverrides, null, 2)
        : '',
    breadcrumbTitle: meta.breadcrumbTitle ?? '',
    cornerstone: meta.cornerstone,
    sitemapInclude: meta.sitemapInclude,
  };
}

const textOrNull = (value: string): string | null => (value.trim() === '' ? null : value.trim());

/** Lee el JSON de ajustes del schema: objeto (o vacío) → valor; cualquier otra cosa → `null` (inválido). */
export function parseOverrides(text: string): Record<string, unknown> | null {
  if (text.trim() === '') return {};
  try {
    const value: unknown = JSON.parse(text);
    return value && typeof value === 'object' && !Array.isArray(value)
      ? (value as Record<string, unknown>)
      : null;
  } catch {
    return null;
  }
}

/** Cambios para `PUT /admin/seo/meta`: todos los campos del formulario (los vacíos como `null`). */
export function toChanges(values: SeoFormValues): SeoMetaChanges | null {
  const overrides = parseOverrides(values.schemaOverrides);
  if (overrides === null) return null;
  return {
    seoTitle: textOrNull(values.seoTitle),
    metaDescription: textOrNull(values.metaDescription),
    focusKeyphrase: textOrNull(values.focusKeyphrase),
    relatedKeyphrases: values.relatedKeyphrases
      .map((k) => k.trim())
      .filter(Boolean)
      .slice(0, 4),
    canonicalUrl: textOrNull(values.canonicalUrl),
    robotsIndex: values.robotsIndex,
    robotsFollow: values.robotsFollow,
    robotsAdvanced: values.robotsAdvanced,
    ogTitle: textOrNull(values.ogTitle),
    ogDescription: textOrNull(values.ogDescription),
    ogImageMediaId: values.ogImageMediaId,
    twitterCard: values.twitterCard,
    schemaType: textOrNull(values.schemaType),
    schemaOverrides: overrides,
    breadcrumbTitle: textOrNull(values.breadcrumbTitle),
    cornerstone: values.cornerstone,
    // `noindex` saca la página del sitemap (la API lo fuerza igual).
    sitemapInclude: values.robotsIndex && values.sitemapInclude,
  };
}

/** Imagen para las vistas previas de compartir. */
export interface SharePreviewImage {
  readonly mediaId: string | null;
  readonly url: string;
  readonly width: number | null;
  readonly height: number | null;
  readonly sizeBytes: number | null;
}

/**
 * Todo lo que el editor necesita saber del contexto para previsualizar sin llamar a la API a cada tecla: nombre y
 * separador del sitio, variables de la plantilla, textos de respaldo (lo que sale si el campo queda vacío) y la URL.
 */
export interface SeoEditorContext {
  readonly entityType: 'page' | 'ally' | 'zone' | 'occasion' | 'listing';
  readonly entityId: string;
  readonly locale: Locale;
  readonly siteName: string;
  readonly separator: string;
  /** URL pública absoluta de la página o entidad (canonical propio). */
  readonly publicUrl: string;
  readonly vars: TemplateVars;
  /** Fichas de variables que se ofrecen en los campos de texto. */
  readonly variables: readonly TemplateVariable[];
  /** Plantillas del tipo (si se conocen: solo `admin` las lee) para el respaldo en vivo. */
  readonly titleTemplate: string | null;
  readonly descriptionTemplate: string | null;
  /** Lo que sale hoy si el campo queda vacío (plantilla ya aplicada por la API, o aproximación). */
  readonly fallbackTitle: string;
  readonly fallbackDescription: string;
  /** Tipo de schema de la plantilla (por omisión). */
  readonly defaultSchemaType: string;
  /** Imagen del sitio para compartir (si la entidad no tiene propia). */
  readonly defaultImage: SharePreviewImage | null;
  /** Imagen propia actual (si hay). */
  readonly ogImage: SharePreviewImage | null;
  /** Grupos de títulos repetidos según la auditoría (para «título único»). `null` = no se sabe. */
  readonly duplicateTitles: ReadonlyArray<{
    readonly value: string;
    readonly items: ReadonlyArray<{
      readonly entityType: string;
      readonly entityId: string;
      readonly locale: Locale;
    }>;
  }> | null;
}
