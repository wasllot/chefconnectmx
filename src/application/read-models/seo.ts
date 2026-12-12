import type { Locale } from '@/domain/shared/types';

/**
 * SEO ya resuelto por la API (plantilla → metadatos propios → variables del catálogo). Es el contrato `ResolvedSeo` de
 * docs/API-CMS.md §1.3: lo devuelven `GET /cms/pages/resolve` (dentro de la página) y `GET /seo/resolve` (aliados, zonas,
 * ocasiones y el listado). Las imágenes vienen con ruta relativa al disco público: la URL es `{mediaBaseUrl}/{path}`.
 *
 * Archivo compartido por el builder (F2) y el módulo SEO (F3): cambiarlo es cambiar el contrato con la API.
 */
export interface ResolvedSeo {
  readonly title: string;
  readonly description: string;
  /** URL absoluta. */
  readonly canonical: string;
  readonly robots: {
    readonly index: boolean;
    readonly follow: boolean;
    readonly advanced: RobotsAdvanced;
    /** La directiva completa ya armada: `"index, follow, max-image-preview:large"`. */
    readonly content: string;
  };
  readonly openGraph: {
    readonly title: string;
    readonly description: string;
    readonly type: 'website' | 'profile';
    readonly url: string;
    readonly locale: 'es_MX' | 'en_US';
    readonly siteName: string;
    readonly image: SeoImage | null;
  };
  readonly twitter: {
    readonly card: 'summary' | 'summary_large_image';
    readonly title: string;
    readonly description: string;
    readonly image: SeoImage | null;
  };
  /** Traducciones publicadas, incluida la propia. No trae `x-default`: lo agrega el front. */
  readonly alternates: readonly SeoAlternate[];
  /** El JSON-LD lo arma el front a partir del tipo y los ajustes manuales. */
  readonly schema: { readonly type: string; readonly overrides: Readonly<Record<string, unknown>> };
  readonly breadcrumbTitle: string | null;
  readonly focusKeyphrase: string | null;
  readonly cornerstone: boolean;
  readonly sitemapInclude: boolean;
}

export interface RobotsAdvanced {
  readonly noarchive: boolean;
  readonly nosnippet: boolean;
  readonly noimageindex: boolean;
  readonly maxSnippet: number | null;
  readonly maxImagePreview: 'none' | 'standard' | 'large' | null;
  readonly maxVideoPreview: number | null;
}

export interface SeoImage {
  /** Ruta relativa al disco público. */
  readonly path: string;
  readonly width: number | null;
  readonly height: number | null;
  readonly alt: string | null;
  readonly mediaId: string | null;
}

export interface SeoAlternate {
  readonly locale: Locale;
  /** Ruta sin prefijo de idioma (`/nosotros`). */
  readonly path: string;
  /** URL absoluta con prefijo de idioma. */
  readonly url: string;
}
