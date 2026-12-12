import type { Metadata } from 'next';
import { allyTypeUrlSegment, type AllyType } from '@/domain/ally/ally-type';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { apiMediaBaseUrl } from '@/lib/media-base';

export const SITE_NAME = 'ChefConnectMX';

/** Imagen por omisión al compartir un enlace (1200×630, logotipo sobre fondo carbón). */
const OG_IMAGE = { url: '/brand/og.png', width: 1200, height: 630, alt: SITE_NAME };

/**
 * Open Graph completo. Next reemplaza el objeto `openGraph` entero cuando una página define el suyo, así que cada página
 * pasa por aquí para conservar el nombre del sitio, el idioma y la imagen de la marca.
 */
export function openGraphFor(
  locale: Locale,
  extra: { title?: string; description?: string; image?: string | null } = {},
): NonNullable<Metadata['openGraph']> {
  return {
    siteName: SITE_NAME,
    locale: locale === 'es' ? 'es_MX' : 'en_US',
    type: 'website',
    ...(extra.title ? { title: extra.title } : {}),
    ...(extra.description ? { description: extra.description } : {}),
    images: extra.image ? [extra.image] : [OG_IMAGE],
  };
}

/** URL pública del sitio (sin barra final). */
export const siteUrl = (): string =>
  (process.env['APP_URL'] ?? 'http://localhost:3000').replace(/\/$/, '');

/**
 * Alternativas de idioma para SEO: URL canónica y etiquetas hreflang (le indican a Google qué versión
 * mostrar según el idioma de quien busca).
 */
export function pageAlternates(locale: Locale, pathFor: (locale: Locale) => string) {
  const base = siteUrl();
  return {
    canonical: `${base}/${locale}${pathFor(locale)}`,
    languages: {
      ...Object.fromEntries(LOCALES.map((l) => [l, `${base}/${l}${pathFor(l)}`])),
      'x-default': `${base}/es${pathFor('es')}`,
    },
  };
}

export const profilePath = (type: AllyType, slug: string, locale: Locale): string =>
  `/${allyTypeUrlSegment(type, locale)}/${slug}`;

/** Serializa JSON-LD sin permitir que un texto cierre la etiqueta <script>. */
export const jsonLd = (data: unknown): string => JSON.stringify(data).replace(/</g, '\\u003c');

/**
 * URL de una foto pública del aliado: `{mediaBaseUrl}/{ruta}` (la base la informa la API en `GET /meta`).
 * `null` si el aliado aún no tiene foto (o, fuera del servidor, si no se conoce la base).
 */
export function mediaUrl(path: string | null): string | null {
  if (!path) return null;
  const base = apiMediaBaseUrl();
  return base ? `${base}/${path}` : null;
}
