import 'server-only';
import { cache } from 'react';
import type { CatalogEntityType } from '@/application/read-models/seo-admin';
import type { ResolvedSeo } from '@/application/read-models/seo';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { entityIdFor } from './sitemap-entries';

/**
 * SEO resuelto de una entidad del catálogo (`GET /seo/resolve`), una sola vez por petición aunque lo pidan
 * `generateMetadata` y la página (para el JSON-LD). `null` si la entidad no existe o si la API falla:
 * quien llama usa entonces sus metadatos en código. Nunca lanza.
 *
 * Se guarda en la caché de datos con la etiqueta `seo:{tipo}:{id}` que la API invalida al editar su SEO. Aliados y zonas
 * llegan por slug: su id sale del índice SEO (`GET /seo/index`, también en caché); si no aparece ahí (recién publicado y el
 * índice aún no se renueva), la consulta va sin caché.
 */
export const resolveEntitySeo = cache(
  async (
    entityType: CatalogEntityType,
    slug: string,
    locale: Locale,
    allyType?: string,
  ): Promise<ResolvedSeo | null> => {
    try {
      const { seo, logger } = await getContainer();
      try {
        const entityId =
          entityType === 'ally' || entityType === 'zone'
            ? await seo
                .entityIndex()
                .then((index) => entityIdFor(index, entityType, slug, allyType))
                .catch(() => undefined)
            : undefined;
        return await seo.resolveEntity({
          entityType,
          slug,
          locale,
          ...(allyType ? { allyType } : {}),
          ...(entityId ? { entityId } : {}),
        });
      } catch (error) {
        logger.warn('seo.resolve_failed', {
          entityType,
          slug,
          locale,
          error: error instanceof Error ? error.message : String(error),
        });
        return null;
      }
    } catch {
      return null;
    }
  },
);
