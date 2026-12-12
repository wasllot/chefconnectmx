import type { Locale } from '@/domain/shared/types';

/**
 * Lo que analiza el motor SEO y de legibilidad (tipo Yoast): una página reducida a texto, en orden de lectura, con sus
 * metadatos ya resueltos. No sabe nada de Puck ni de bloques: el builder (F2) convierte el contenido de una página en un
 * `SeoDocument` (`src/web/cms/seo-document.ts`) y el módulo SEO (F3) lo analiza (`src/domain/seo/analysis/`).
 *
 * Archivo compartido por el builder y el módulo SEO: cambiarlo es cambiar el contrato entre los dos.
 */
export interface SeoDocument {
  readonly locale: Locale;
  /** Ruta pública con prefijo de idioma (`/es/nosotros`, `/es`). */
  readonly path: string;
  /** Título SEO tal como saldrá en `<title>` (plantilla ya aplicada). */
  readonly seoTitle: string;
  /** Meta descripción tal como saldrá (plantilla ya aplicada); vacía si no hay. */
  readonly metaDescription: string;
  readonly focusKeyphrase: string | null;
  readonly relatedKeyphrases: readonly string[];
  /** Contenido «piedra angular»: el análisis le exige más (longitud, enlaces). */
  readonly cornerstone: boolean;
  /** Texto visible en orden de lectura. Los títulos de sección cuentan como encabezados. */
  readonly blocks: readonly SeoTextBlock[];
  readonly images: readonly SeoDocumentImage[];
  readonly links: readonly SeoDocumentLink[];
}

export type SeoTextBlock =
  | { readonly kind: 'heading'; readonly level: 1 | 2 | 3 | 4 | 5 | 6; readonly text: string }
  | { readonly kind: 'paragraph'; readonly text: string }
  | { readonly kind: 'listItem'; readonly text: string }
  | { readonly kind: 'quote'; readonly text: string };

export interface SeoDocumentImage {
  /** Texto alternativo; vacío si no tiene (decorativa o sin describir). */
  readonly alt: string;
  readonly src: string;
}

export interface SeoDocumentLink {
  readonly href: string;
  readonly text: string;
  /** Apunta al propio sitio (ruta relativa o uno de los hosts propios). */
  readonly internal: boolean;
  readonly nofollow: boolean;
}
