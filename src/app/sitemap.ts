import type { MetadataRoute } from 'next';
import type { SitemapPage } from '@/application/read-models/seo-admin';
import { OCCASIONS } from '@/lib/occasions';
import { getContainer } from '@/infrastructure/container';
import {
  builderEntries,
  codeEntries,
  indexEntries,
  indexExclusions,
  mergeEntries,
  withoutExcluded,
  type SitemapEntry,
} from '@/web/seo/sitemap-entries';
import { profilePath, siteUrl } from '@/web/site';

export const dynamic = 'force-dynamic';

/**
 * Mapa del sitio para Google: páginas públicas en código, páginas del builder publicadas (`GET /cms/pages/index`) y
 * perfiles de aliados, zonas, ocasiones y el listado, cada una con sus alternativas es/en. Sin `priority` ni `changefreq`
 * (Google los ignora) y con `lastModified` solo donde la fecha es real.
 *
 * Las entidades salen del índice SEO de la API (`GET /seo/index`), en una sola llamada guardada en la caché de datos (se
 * invalida con `seo` y `cms:sitemap`): trae sus rutas y, por idioma, si el panel SEO las dejó fuera del
 * sitemap (`noindex` o `sitemapInclude: false`); esas se quitan, también del hreflang de su traducción. Si el índice no
 * responde, las entidades salen del catálogo y se incluyen todas (como antes ante cualquier falla).
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = siteUrl();
  const { seo, logger } = await getContainer();
  const [index, pages] = await Promise.all([
    seo.entityIndex().catch((error: unknown): null => {
      logger.warn('seo.sitemap_index_failed', {
        error: error instanceof Error ? error.message : String(error),
      });
      return null;
    }),
    seo.sitemapPages().catch((): SitemapPage[] => []),
  ]);

  const entries = mergeEntries(
    builderEntries(base, pages),
    codeEntries(base, () => ''),
    ...(index ? [indexEntries(base, index)] : await catalogEntries(base)),
    codeEntries(base, () => '/how-it-works'),
    codeEntries(base, () => '/guarantee'),
    codeEntries(base, () => '/verification'),
    codeEntries(base, () => '/faq'),
    codeEntries(base, () => '/become-an-ally'),
    codeEntries(base, () => '/legal/terms'),
    codeEntries(base, () => '/legal/privacy'),
  );

  return withoutExcluded(entries, index ? indexExclusions(base, index) : new Set()).map(
    (entry) => ({
      url: entry.url,
      ...(entry.lastModified ? { lastModified: entry.lastModified } : {}),
      alternates: { languages: { ...entry.alternates.languages } },
    }),
  );
}

/** Respaldo sin el índice SEO: el listado, los aliados publicados, las zonas y las ocasiones, todos incluidos. */
async function catalogEntries(base: string): Promise<SitemapEntry[][]> {
  const { catalog } = await getContainer();
  const [allies, zones] = await Promise.all([
    catalog.listPublicSlugs().catch(() => []),
    catalog.listZones().catch(() => []),
  ]);
  return [
    codeEntries(base, () => '/allies'),
    ...allies.map((ally) =>
      codeEntries(base, (locale) => profilePath(ally.type, ally.slug, locale), ally.updatedAt),
    ),
    ...zones.map((zone) => codeEntries(base, () => `/zones/${zone.slug}`)),
    ...OCCASIONS.map((occasion) => codeEntries(base, () => `/occasions/${occasion}`)),
  ];
}
