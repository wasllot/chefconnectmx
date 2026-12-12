import type { CmsMediaRef } from '@/application/read-models/cms';
import type { AllyCardData, ListLink, ReviewItem, TitledItem } from '@/components/sections';
import type { Locale } from '@/domain/shared/types';
import type { BlockProps } from '@/web/cms/blocks';

/**
 * Datos de los bloques dinámicos (aliados, zonas, ocasiones, reseñas). Se resuelven en el servidor antes de pintar: en el
 * sitio público al pedir la página y en el editor con una Server Action cuando cambian las consultas.
 */
export interface CmsDynamicData {
  readonly zones: readonly ListLink[];
  /** Aliados por consulta (`allyQueryKey`). */
  readonly allies: Readonly<Record<string, readonly AllyCardData[]>>;
  /** Reseñas reales más recientes (nunca inventadas). */
  readonly reviews: readonly ReviewItem[];
  readonly occasions: readonly ListLink[];
  /** Garantías que reemplazan a las reseñas mientras no haya (estado vacío del bloque). */
  readonly reviewFallback: readonly TitledItem[];
}

export const EMPTY_DYNAMIC_DATA: CmsDynamicData = {
  zones: [],
  allies: {},
  reviews: [],
  occasions: [],
  reviewFallback: [],
};

/** Lo que un bloque necesita para pintarse, igual en el servidor y en el lienzo del editor. */
export interface BlockContext {
  readonly locale: Locale;
  /** Origen del sitio (enlaces a otro idioma escritos con prefijo). */
  readonly siteOrigin: string;
  /** Base de las URL de los medios (`{mediaBaseUrl}/{path}`), o `null` si aún no se conoce. */
  readonly mediaBaseUrl: string | null;
  /** Medios del contenido por `mediaId`. */
  readonly media: Readonly<Record<string, CmsMediaRef>>;
  readonly data: CmsDynamicData;
  /** Lienzo del editor: muestra avisos donde el sitio público no pinta nada. */
  readonly editing: boolean;
  /** Textos de los avisos del lienzo (solo en el editor). */
  readonly notices?: {
    readonly empty: string;
    readonly embedNotAllowed: string;
    readonly noAllies: string;
  };
}

export type AllyQuery = Pick<BlockProps<'FeaturedAllies'>, 'allyType' | 'zone' | 'limit'>;

export const DEFAULT_ALLY_LIMIT = 3;

/** Clave estable de una consulta de aliados (`chef|sayulita|3`). */
export const allyQueryKey = (query: AllyQuery): string =>
  `${query.allyType && query.allyType !== 'any' ? query.allyType : 'any'}|${query.zone?.trim() || 'any'}|${
    query.limit ?? DEFAULT_ALLY_LIMIT
  }`;
