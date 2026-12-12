import 'server-only';
import type { Metadata } from 'next';
import type { ResolvedSeo } from '@/application/read-models/seo';
import type { Locale } from '@/domain/shared/types';
import { resolveEntitySeo } from './entity-seo';
import { seoMetadata } from './metadata';

/** Entidad del catálogo con SEO propio (`GET /seo/resolve`). Las páginas del builder traen su SEO en `resolve`. */
export type EntitySeoQuery =
  | {
      readonly entityType: 'ally';
      readonly slug: string;
      /** Segmento de la URL o tipo (`chef`, `mixologo`, `mixologist`, `sommelier`). */
      readonly allyType: string;
      readonly locale: Locale;
    }
  | { readonly entityType: 'zone'; readonly slug: string; readonly locale: Locale }
  | { readonly entityType: 'occasion'; readonly slug: string; readonly locale: Locale }
  | { readonly entityType: 'listing'; readonly slug: 'allies'; readonly locale: Locale };

/**
 * SEO resuelto de una entidad (o `null`), una sola consulta por petición: la comparten `generateMetadata` y el JSON-LD
 * de la página.
 */
export function entitySeo(query: EntitySeoQuery): Promise<ResolvedSeo | null> {
  return resolveEntitySeo(
    query.entityType,
    query.slug,
    query.locale,
    query.entityType === 'ally' ? query.allyType : undefined,
  );
}

/**
 * Metadatos de una entidad del catálogo: el SEO resuelto por la API (plantillas + lo editado en el panel SEO) o, si la API
 * no responde, `fallback` tal cual. Nunca lanza.
 *
 * Contrato entre el builder (F2, que lo usa en `[type]/[slug]`) y el módulo SEO (F3, que lo implementa y lo usa en zonas,
 * ocasiones y el listado).
 */
export async function entitySeoMetadata(
  query: EntitySeoQuery,
  fallback: Metadata,
): Promise<Metadata> {
  const seo = await entitySeo(query);
  if (!seo) return fallback;
  try {
    return seoMetadata(seo);
  } catch {
    return fallback;
  }
}
