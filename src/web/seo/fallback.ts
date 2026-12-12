import type { ResolvedSeo } from '@/application/read-models/seo';
import { LOCALES, type Locale } from '@/domain/shared/types';

/**
 * SEO «resuelto» a partir de los metadatos escritos en código, para cuando la API no respondió: así el JSON-LD sale igual, con los mismos títulos que el `<title>` de respaldo.
 */
export function fallbackSeo(input: {
  readonly title: string;
  readonly description: string;
  readonly locale: Locale;
  /** Ruta sin idioma (`/zones/sayulita`); la misma en ambos idiomas. */
  readonly path: string;
  readonly siteUrl: string;
  readonly siteName: string;
  readonly schemaType: string;
  readonly breadcrumbTitle?: string;
}): ResolvedSeo {
  const urlFor = (locale: Locale) =>
    `${input.siteUrl}/${locale}${input.path === '/' ? '' : input.path}`;
  const canonical = urlFor(input.locale);
  return {
    title: input.title,
    description: input.description,
    canonical,
    robots: {
      index: true,
      follow: true,
      advanced: {
        noarchive: false,
        nosnippet: false,
        noimageindex: false,
        maxSnippet: null,
        maxImagePreview: null,
        maxVideoPreview: null,
      },
      content: 'index, follow',
    },
    openGraph: {
      title: input.title,
      description: input.description,
      type: 'website',
      url: canonical,
      locale: input.locale === 'es' ? 'es_MX' : 'en_US',
      siteName: input.siteName,
      image: null,
    },
    twitter: {
      card: 'summary_large_image',
      title: input.title,
      description: input.description,
      image: null,
    },
    alternates: LOCALES.map((locale) => ({ locale, path: input.path, url: urlFor(locale) })),
    schema: { type: input.schemaType, overrides: {} },
    breadcrumbTitle: input.breadcrumbTitle ?? null,
    focusKeyphrase: null,
    cornerstone: false,
    sitemapInclude: true,
  };
}
