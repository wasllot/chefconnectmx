import type { ResolvedSeo } from '@/application/read-models/seo';
import type { PublicSeoSettings } from '@/application/read-models/seo-admin';

/**
 * JSON-LD de una página o entidad (docs/research/03 §3.5.5), a partir del SEO resuelto por la API: un `@graph` con el
 * sitio (`WebSite`), la organización (`Organization`, con los datos de `GET /seo/settings`), la página según
 * `schema.type` y las migas de pan (`BreadcrumbList`). Los ajustes manuales (`schema.overrides`) se mezclan sobre el
 * nodo principal. El `FAQPage` no va aquí: lo emite la sección de preguntas frecuentes.
 */

export interface JsonLdBreadcrumb {
  readonly name: string;
  /** URL absoluta. */
  readonly url: string;
}

export interface JsonLdInput {
  readonly seo: ResolvedSeo;
  readonly breadcrumbs: readonly JsonLdBreadcrumb[];
  /** Ajustes públicos (organización); `null` si la API no respondió: se usan el nombre del sitio y la URL. */
  readonly settings: PublicSeoSettings | null;
  /** URL pública del sitio, sin barra final. */
  readonly siteUrl: string;
  /** URL absoluta de un medio a partir de su ruta relativa (o `null`). */
  readonly mediaUrlFor: (path: string) => string | null;
}

type Node = Record<string, unknown>;

/** Tipos de página que se emiten tal cual (el resto se traduce abajo). */
const PAGE_TYPES = new Set(['WebPage', 'AboutPage', 'ContactPage', 'CollectionPage']);

const absolute = (url: string | null, siteUrl: string): string | null => {
  if (!url) return null;
  if (/^https?:\/\//i.test(url)) return url;
  return `${siteUrl}${url.startsWith('/') ? '' : '/'}${url}`;
};

/** Ajustes manuales sin las claves que romperían el documento (`@context`, `@graph`). */
function safeOverrides(overrides: Readonly<Record<string, unknown>>): Node {
  const { '@context': _context, '@graph': _graph, ...rest } = overrides;
  return rest;
}

export function buildSeoJsonLd(input: JsonLdInput): Node {
  const { seo, breadcrumbs, settings, siteUrl, mediaUrlFor } = input;
  const canonical = seo.canonical;
  const language = seo.openGraph.locale === 'en_US' ? 'en-US' : 'es-MX';
  const siteName = settings?.siteName || seo.openGraph.siteName;
  const orgId = `${siteUrl}/#organization`;
  const websiteId = `${siteUrl}/#website`;
  const pageId = `${canonical}#webpage`;
  const breadcrumbId = `${canonical}#breadcrumb`;
  const image = seo.openGraph.image
    ? absolute(mediaUrlFor(seo.openGraph.image.path), siteUrl)
    : null;
  const hasBreadcrumbs = breadcrumbs.length >= 2;

  const organization = organizationNode(orgId, siteName, siteUrl, settings, mediaUrlFor);
  const website: Node = {
    '@type': 'WebSite',
    '@id': websiteId,
    url: siteUrl,
    name: siteName,
    inLanguage: language,
    publisher: { '@id': orgId },
  };

  const page: Node = {
    '@type': 'WebPage',
    '@id': pageId,
    url: canonical,
    name: seo.title,
    ...(seo.description ? { description: seo.description } : {}),
    inLanguage: language,
    isPartOf: { '@id': websiteId },
    ...(image ? { primaryImageOfPage: { '@type': 'ImageObject', url: image } } : {}),
    ...(hasBreadcrumbs ? { breadcrumb: { '@id': breadcrumbId } } : {}),
  };

  const type = seo.schema.type;
  const overrides = safeOverrides(seo.schema.overrides);
  const entityName = seo.breadcrumbTitle || breadcrumbs.at(-1)?.name || seo.openGraph.title;
  const graph: Node[] = [];

  if (PAGE_TYPES.has(type)) {
    graph.push({ ...page, '@type': type, ...overrides });
  } else if (type === 'Person') {
    // Perfil de una persona: la página es un `ProfilePage` cuya entidad principal es la `Person`.
    graph.push({
      ...page,
      '@type': 'ProfilePage',
      mainEntity: {
        '@type': 'Person',
        '@id': `${canonical}#person`,
        name: entityName,
        url: canonical,
        ...(image ? { image } : {}),
        ...overrides,
      },
    });
  } else if (type === 'Service') {
    graph.push(page, {
      '@type': 'Service',
      '@id': `${canonical}#service`,
      name: entityName,
      ...(seo.description ? { description: seo.description } : {}),
      url: canonical,
      provider: { '@id': orgId },
      ...(image ? { image } : {}),
      mainEntityOfPage: { '@id': pageId },
      ...overrides,
    });
  } else if (type === 'Article') {
    graph.push(page, {
      '@type': 'Article',
      '@id': `${canonical}#article`,
      headline: seo.title.slice(0, 110),
      ...(seo.description ? { description: seo.description } : {}),
      url: canonical,
      inLanguage: language,
      mainEntityOfPage: { '@id': pageId },
      publisher: { '@id': orgId },
      ...(image ? { image } : {}),
      ...overrides,
    });
  } else if (type === 'ItemList') {
    graph.push({
      ...page,
      '@type': 'CollectionPage',
      mainEntity: { '@type': 'ItemList', ...overrides },
    });
  } else if (type === 'Organization') {
    // La organización es la entidad principal de la página: los ajustes manuales la completan.
    graph.push({ ...page, '@type': 'AboutPage', about: { '@id': orgId } });
    Object.assign(organization, overrides);
  } else {
    // `FAQPage` (lo emite la sección de preguntas) y cualquier tipo desconocido: página web genérica.
    graph.push({ ...page, ...overrides, '@type': 'WebPage' });
  }

  graph.push(website, organization);

  if (hasBreadcrumbs) {
    graph.push({
      '@type': 'BreadcrumbList',
      '@id': breadcrumbId,
      itemListElement: breadcrumbs.map((crumb, index) => ({
        '@type': 'ListItem',
        position: index + 1,
        name: crumb.name,
        // El último elemento puede omitir `item` (es la página actual); se incluye por claridad.
        item: absolute(crumb.url, siteUrl),
      })),
    });
  }

  return { '@context': 'https://schema.org', '@graph': graph };
}

function organizationNode(
  id: string,
  siteName: string,
  siteUrl: string,
  settings: PublicSeoSettings | null,
  mediaUrlFor: (path: string) => string | null,
): Node {
  const org = settings?.organization;
  const logo = org?.logo
    ? absolute(mediaUrlFor(org.logo.path), siteUrl)
    : `${siteUrl}/brand/pin.png`;
  return {
    '@type': 'Organization',
    '@id': id,
    name: org?.name || siteName,
    ...(org?.legalName ? { legalName: org.legalName } : {}),
    url: org?.url || siteUrl,
    ...(logo ? { logo: { '@type': 'ImageObject', url: logo } } : {}),
    ...(org?.sameAs.length ? { sameAs: [...org.sameAs] } : {}),
    ...(org?.email ? { email: org.email } : {}),
    ...(org?.phone ? { telephone: org.phone } : {}),
    ...(org?.email || org?.phone
      ? {
          contactPoint: {
            '@type': 'ContactPoint',
            contactType: 'customer service',
            ...(org.email ? { email: org.email } : {}),
            ...(org.phone ? { telephone: org.phone } : {}),
            availableLanguage: ['es', 'en'],
          },
        }
      : {}),
  };
}

/** `ItemList` simple (aliados de una zona u ocasión) para acompañar a un `CollectionPage`. */
export function itemListJsonLd(
  name: string,
  items: ReadonlyArray<{ readonly name: string; readonly url: string }>,
): Node | null {
  if (items.length === 0) return null;
  return {
    '@context': 'https://schema.org',
    '@type': 'ItemList',
    name,
    numberOfItems: items.length,
    itemListElement: items.map((item, index) => ({
      '@type': 'ListItem',
      position: index + 1,
      name: item.name,
      url: item.url,
    })),
  };
}
