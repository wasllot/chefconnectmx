import type { SeoIndexEntry, SitemapPage } from '@/application/read-models/seo-admin';
import { allyTypeFromUrlSegment } from '@/domain/ally/ally-type';
import { LOCALES, type Locale } from '@/domain/shared/types';

/** Entrada del sitemap (la forma de `MetadataRoute.Sitemap` sin `priority`, que Google ignora). */
export interface SitemapEntry {
  readonly url: string;
  readonly lastModified?: Date;
  readonly alternates: { readonly languages: Readonly<Record<string, string>> };
}

/** URL pública: `/{idioma}{ruta}`; la portada (`/` o `''`) es `/{idioma}`. */
export const localeUrl = (base: string, locale: Locale, path: string): string =>
  `${base}/${locale}${path === '/' ? '' : path}`;

/** Una página en código, en todos los idiomas, con sus alternativas. */
export function codeEntries(
  base: string,
  pathFor: (locale: Locale) => string,
  lastModified?: Date,
): SitemapEntry[] {
  const languages = Object.fromEntries(
    LOCALES.map((locale) => [locale, localeUrl(base, locale, pathFor(locale))]),
  );
  return LOCALES.map((locale) => ({
    url: localeUrl(base, locale, pathFor(locale)),
    ...(lastModified ? { lastModified } : {}),
    alternates: { languages },
  }));
}

/**
 * Páginas del builder (`GET /cms/pages/index`): ya vienen solo las publicadas e indexables, cada una con las
 * traducciones publicadas (hreflang solo entre versiones publicadas).
 */
export function builderEntries(base: string, pages: readonly SitemapPage[]): SitemapEntry[] {
  return pages.map((page) => {
    const alternates = page.alternates.length
      ? page.alternates
      : [{ locale: page.locale, path: page.path }];
    return {
      url: localeUrl(base, page.locale, page.path),
      ...(page.updatedAt ? { lastModified: page.updatedAt } : {}),
      alternates: {
        languages: Object.fromEntries(
          alternates.map((alternate) => [
            alternate.locale,
            localeUrl(base, alternate.locale, alternate.path),
          ]),
        ),
      },
    };
  });
}

/**
 * Entidades del índice SEO (`GET /seo/index`: aliados publicados, zonas, ocasiones y el listado), cada una en todos los
 * idiomas con sus alternativas y, si se conoce, su fecha real. Las rutas son las de la API (las mismas de su canonical).
 */
export function indexEntries(base: string, index: readonly SeoIndexEntry[]): SitemapEntry[] {
  return index.flatMap((entity) =>
    codeEntries(base, (locale) => entity.paths[locale], entity.updatedAt ?? undefined),
  );
}

/** URL que el índice marca fuera del sitemap (`noindex` o `sitemapInclude: false`), por idioma. */
export function indexExclusions(base: string, index: readonly SeoIndexEntry[]): Set<string> {
  return new Set(
    index.flatMap((entity) =>
      LOCALES.filter((locale) => !entity.sitemap[locale]).map((locale) =>
        localeUrl(base, locale, entity.paths[locale]),
      ),
    ),
  );
}

/**
 * Id de una entidad del catálogo por su slug (y, en aliados, su tipo o segmento de URL: `mixologo`), o `undefined`. Sirve
 * para pedir su SEO con la etiqueta de caché `seo:{tipo}:{id}` que la API invalida al editarlo.
 */
export function entityIdFor(
  index: readonly SeoIndexEntry[],
  entityType: SeoIndexEntry['entityType'],
  slug: string,
  allyType?: string,
): string | undefined {
  const type = allyType ? (allyTypeFromUrlSegment(allyType) ?? allyType) : null;
  return index.find(
    (entity) =>
      entity.entityType === entityType &&
      entity.slug === slug &&
      (entityType !== 'ally' || type === null || entity.allyType === type),
  )?.entityId;
}

/**
 * Une listas de entradas sin repetir URL. Si una URL aparece en varias (la portada del builder y la de código), gana la
 * primera lista que la trae (por eso las páginas del builder van primero: traen su fecha real).
 */
export function mergeEntries(...lists: ReadonlyArray<readonly SitemapEntry[]>): SitemapEntry[] {
  const seen = new Map<string, SitemapEntry>();
  for (const list of lists) {
    for (const entry of list) if (!seen.has(entry.url)) seen.set(entry.url, entry);
  }
  return [...seen.values()];
}

/**
 * Quita del sitemap las URL que el panel SEO marcó fuera (`sitemapInclude: false` o `noindex`) y las saca también de
 * las alternativas de idioma de las demás.
 */
export function withoutExcluded(
  entries: readonly SitemapEntry[],
  excluded: ReadonlySet<string>,
): SitemapEntry[] {
  if (excluded.size === 0) return [...entries];
  return entries
    .filter((entry) => !excluded.has(entry.url))
    .map((entry) => ({
      ...entry,
      alternates: {
        languages: Object.fromEntries(
          Object.entries(entry.alternates.languages).filter(([, url]) => !excluded.has(url)),
        ),
      },
    }));
}

/** Corre tareas con un máximo de concurrencia (para no saturar la API con una consulta por entidad). */
export async function mapLimited<T, R>(
  items: readonly T[],
  limit: number,
  task: (item: T) => Promise<R>,
): Promise<R[]> {
  const results: R[] = new Array(items.length);
  let next = 0;
  const workers = Array.from({ length: Math.min(limit, items.length) }, async () => {
    while (next < items.length) {
      const index = next++;
      results[index] = await task(items[index]!);
    }
  });
  await Promise.all(workers);
  return results;
}
