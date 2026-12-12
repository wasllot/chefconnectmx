import type { Metadata } from 'next';
import type { ResolvedSeo, SeoImage } from '@/application/read-models/seo';
import { routing } from '@/i18n/routing';
import { mediaUrl } from '@/web/site';

/** Imagen de la marca para compartir cuando la API no tiene ninguna (1200×630, en `public/brand/og.png`). */
const BRAND_OG_IMAGE = { url: '/brand/og.png', width: 1200, height: 630 };

/**
 * Convierte el SEO resuelto por la API en el `Metadata` de Next (título, descripción, canonical, robots, hreflang con
 * `x-default`, Open Graph y Twitter). Lo usan las páginas del builder (F2) y las de entidades: aliados, zonas, ocasiones
 * y el listado (F3).
 *
 * Contrato entre el builder y el módulo SEO: la firma no cambia; el módulo SEO puede enriquecer el resultado.
 */
export function seoMetadata(seo: ResolvedSeo): Metadata {
  const languages: Record<string, string> = Object.fromEntries(
    seo.alternates.map((alternate) => [alternate.locale, alternate.url]),
  );
  const fallback =
    seo.alternates.find((alternate) => alternate.locale === routing.defaultLocale) ??
    seo.alternates[0];
  if (fallback) languages['x-default'] = fallback.url;

  const { advanced } = seo.robots;
  const ogImage = imageFor(seo.openGraph.image) ?? {
    ...BRAND_OG_IMAGE,
    alt: seo.openGraph.siteName,
  };
  const twitterImage = imageFor(seo.twitter.image) ?? ogImage;
  const description = seo.description.trim() || null;

  return {
    // El título ya trae el nombre del sitio y el separador (plantillas SEO): no pasa por la plantilla del layout.
    title: { absolute: seo.title },
    description,
    alternates: { canonical: seo.canonical, languages },
    robots: {
      index: seo.robots.index,
      follow: seo.robots.follow,
      ...(advanced.noarchive ? { noarchive: true } : {}),
      ...(advanced.nosnippet ? { nosnippet: true } : {}),
      ...(advanced.noimageindex ? { noimageindex: true } : {}),
      ...(advanced.maxSnippet !== null ? { 'max-snippet': advanced.maxSnippet } : {}),
      ...(advanced.maxImagePreview !== null
        ? { 'max-image-preview': advanced.maxImagePreview }
        : {}),
      ...(advanced.maxVideoPreview !== null
        ? { 'max-video-preview': advanced.maxVideoPreview }
        : {}),
    },
    openGraph: {
      title: seo.openGraph.title || seo.title,
      ...(seo.openGraph.description || description
        ? { description: seo.openGraph.description || description || '' }
        : {}),
      type: seo.openGraph.type,
      url: seo.openGraph.url || seo.canonical,
      locale: seo.openGraph.locale,
      alternateLocale: seo.alternates
        .filter((alternate) => alternate.url !== seo.canonical)
        .map((alternate) => (alternate.locale === 'es' ? 'es_MX' : 'en_US')),
      siteName: seo.openGraph.siteName,
      images: [ogImage],
    },
    twitter: {
      card: seo.twitter.card,
      title: seo.twitter.title || seo.openGraph.title || seo.title,
      ...(seo.twitter.description || description
        ? { description: seo.twitter.description || description || '' }
        : {}),
      images: [twitterImage],
    },
  };
}

function imageFor(image: SeoImage | null) {
  if (!image) return null;
  const url = mediaUrl(image.path);
  if (!url) return null;
  return {
    url,
    ...(image.width ? { width: image.width } : {}),
    ...(image.height ? { height: image.height } : {}),
    ...(image.alt ? { alt: image.alt } : {}),
  };
}
