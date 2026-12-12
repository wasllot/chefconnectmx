import { getTranslations } from 'next-intl/server';
import { itemListJsonLd } from '@/web/seo/json-ld';
import { entitySeo, type EntitySeoQuery } from '@/web/seo/entity-metadata';
import { fallbackSeo } from '@/web/seo/fallback';
import { SITE_NAME, jsonLd, siteUrl } from '@/web/site';
import { SeoJsonLd } from './seo-json-ld';

/**
 * JSON-LD de una página de entidad del catálogo (zona, ocasión, listado): el SEO resuelto por la API (el mismo que el
 * `<title>`, sin otra consulta) o, si la API no responde, uno armado con los metadatos en código. Agrega las migas de pan
 * «Inicio › …» y, si se pasan, un `ItemList` con los aliados que muestra la página.
 */
export async function EntityJsonLd({
  query,
  fallback,
  crumbs,
  items,
}: {
  readonly query: EntitySeoQuery;
  /** Metadatos en código (respaldo) y tipo de schema por omisión. */
  readonly fallback: {
    readonly title: string;
    readonly description: string;
    readonly path: string;
    readonly schemaType: string;
  };
  /** Migas después de «Inicio» (nombre y ruta sin idioma); la última es la página. */
  readonly crumbs: ReadonlyArray<{ readonly name: string; readonly path: string }>;
  readonly items?: ReadonlyArray<{ readonly name: string; readonly path: string }>;
}) {
  const base = siteUrl();
  const locale = query.locale;
  const t = await getTranslations({ locale, namespace: 'seo.breadcrumbs' });
  const resolved =
    (await entitySeo(query)) ??
    fallbackSeo({
      ...fallback,
      locale,
      siteUrl: base,
      siteName: SITE_NAME,
      ...(crumbs.at(-1) ? { breadcrumbTitle: crumbs.at(-1)!.name } : {}),
    });
  const url = (path: string) => `${base}/${locale}${path === '/' ? '' : path}`;
  const breadcrumbs = [
    { name: t('home'), url: url('/') },
    ...crumbs.map((crumb, index) => ({
      // La última miga usa el «título de migas» del panel SEO si lo hay.
      name: index === crumbs.length - 1 ? (resolved.breadcrumbTitle ?? crumb.name) : crumb.name,
      url: url(crumb.path),
    })),
  ];
  const list = items
    ? itemListJsonLd(
        breadcrumbs.at(-1)?.name ?? resolved.title,
        items.map((item) => ({ name: item.name, url: url(item.path) })),
      )
    : null;

  return (
    <>
      <SeoJsonLd seo={resolved} breadcrumbs={breadcrumbs} />
      {list && (
        <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(list) }} />
      )}
    </>
  );
}
