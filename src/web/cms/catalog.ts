import shared from '../../../shared/cms-blocks.json';

/**
 * Catálogo compartido del builder (`shared/cms-blocks.json`): el mismo archivo que lee la API para validar. Cambiarlo es
 * cambiar el contrato con la API (docs/API-CMS.md). Las pruebas de contrato (`contract.test.ts`) exigen que el config de
 * Puck, las carpetas de `src/app/[locale]` y este archivo coincidan.
 */
export interface SharedBlock {
  readonly type: string;
  readonly label: { readonly es: string; readonly en: string };
  /** Campos que guardan HTML (`body`, `items[].answer`): se sanean al guardar (API) y al pintar (aquí). */
  readonly richText: readonly string[];
  /** Los datos se resuelven en el servidor al pintar (aliados, zonas, ocasiones, reseñas). */
  readonly dynamic?: boolean;
}

export const CMS_CATALOG = shared as {
  readonly version: number;
  readonly contentSchema: number;
  readonly puckVersion: string;
  readonly blocks: readonly SharedBlock[];
  readonly embedHosts: readonly string[];
  readonly globals: readonly string[];
  readonly reservedSegments: readonly string[];
  readonly editablePaths: readonly string[];
  readonly limits: {
    readonly maxBytes: number;
    readonly maxDepth: number;
    readonly maxNodes: number;
    readonly maxStringLength: number;
    readonly maxRichTextLength: number;
  };
};

export const BLOCK_TYPES = CMS_CATALOG.blocks.map((block) => block.type);
export const CONTENT_SCHEMA = CMS_CATALOG.contentSchema;
export const PUCK_VERSION = CMS_CATALOG.puckVersion;
export const EMBED_HOSTS: ReadonlySet<string> = new Set(CMS_CATALOG.embedHosts);
export const RESERVED_SEGMENTS: ReadonlySet<string> = new Set(CMS_CATALOG.reservedSegments);
export const EDITABLE_PATHS: ReadonlySet<string> = new Set(CMS_CATALOG.editablePaths);
export const CMS_LIMITS = CMS_CATALOG.limits;

export const blockLabel = (type: string, locale: 'es' | 'en'): string =>
  CMS_CATALOG.blocks.find((block) => block.type === type)?.label[locale] ?? type;
