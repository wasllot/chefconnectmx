import 'server-only';
import type { Metadata } from 'next';
import { unstable_cache } from 'next/cache';
import { cookies, draftMode, headers } from 'next/headers';
import { notFound, permanentRedirect, redirect } from 'next/navigation';
import { cache } from 'react';
import type { CmsGateway } from '@/application/ports/cms';
import {
  CMS_CACHE_SECONDS,
  CMS_TAGS,
  type CmsResolution,
  type CmsResolvedPage,
} from '@/application/read-models/cms';
import type { Locale } from '@/domain/shared/types';
import { routing } from '@/i18n/routing';
import { getContainer } from '@/infrastructure/container';
import { seoMetadata } from '@/web/seo/metadata';
import { reportNotFound } from '@/web/seo/not-found';
import { pageAlternates } from '@/web/site';
import { EDITABLE_PATHS } from './catalog';
import { publicPath, translationPath } from './paths';

/** Cookie (httpOnly) con el token de vista previa; la pone `/api/draft` junto con Draft Mode. */
export const PREVIEW_COOKIE = 'cc_cms_preview';

export type LoadedCmsPage =
  | { readonly kind: 'page'; readonly page: CmsResolvedPage; readonly preview: boolean }
  | { readonly kind: 'redirect'; readonly to: string; readonly status: number }
  | { readonly kind: 'not_found' }
  /** La API no respondió: lo público cae al contenido en código. */
  | { readonly kind: 'unavailable' };

/**
 * Resolución publicada de una ruta, en la caché de datos con las etiquetas de docs/API-CMS.md §6.
 *
 * Se guarda la **resolución** (página, redirección o «no hay página») y no la respuesta HTTP: la caché de `fetch` solo
 * guarda respuestas 200 y nunca reemplaza una 200 vencida por un 404, así que una página despublicada seguiría saliendo
 * para siempre si el aviso de revalidación no llega (cola detenida) o se pierde (Next guarda en memoria las etiquetas
 * invalidadas y las olvida al reiniciar). Aquí el «no hay página» también se guarda: en el peor caso se sirve una vez la
 * versión vieja tras `CMS_CACHE_SECONDS` y la siguiente visita ya ve la correcta. Un fallo técnico lanza y no se guarda.
 */
function resolvePublished(cms: CmsGateway, locale: Locale, path: string): Promise<CmsResolution> {
  return unstable_cache(() => cms.resolvePage(locale, path), ['cms-resolve', locale, path], {
    tags: [CMS_TAGS.all, CMS_TAGS.path(locale, path)],
    revalidate: CMS_CACHE_SECONDS,
  })();
}

/**
 * Página del CMS de una ruta (sin prefijo de idioma). Con Draft Mode y un token de vista previa de **esta** página se
 * pinta la versión de trabajo; si no, la publicada (`resolvePublished`). Se comparte entre `generateMetadata` y la página
 * (`React.cache`). Nunca lanza.
 */
export const loadCmsPage = cache(async (locale: Locale, path: string): Promise<LoadedCmsPage> => {
  let cms;
  try {
    ({ cms } = await getContainer());
  } catch (error) {
    console.error('[cms] contenedor no disponible', error);
    return { kind: 'unavailable' };
  }

  try {
    const draft = await draftMode();
    if (draft.isEnabled) {
      const token = (await cookies()).get(PREVIEW_COOKIE)?.value;
      const page = token ? await cms.previewPage(token) : null;
      if (page && page.locale === locale && page.path === path) {
        return { kind: 'page', page, preview: true };
      }
    }
    const resolution = await resolvePublished(cms, locale, path);
    return resolution.kind === 'page' ? { ...resolution, preview: false } : resolution;
  } catch (error) {
    console.error(`[cms] no se pudo resolver ${publicPath(locale, path)}`, error);
    return { kind: 'unavailable' };
  }
});

/** Página publicada que reemplaza a una página en código (portada, cómo funciona…), o `null` para pintar la de código. */
export async function cmsOverride(
  locale: Locale,
  path: string,
): Promise<(LoadedCmsPage & { kind: 'page' }) | null> {
  const loaded = await loadCmsPage(locale, path);
  return loaded.kind === 'page' ? loaded : null;
}

/**
 * Traducción de una ruta que no existe en este idioma pero sí en otro. El selector de idioma conserva la ruta
 * (`/es/quienes-somos` → `/en/quienes-somos`), y en el builder cada idioma tiene la suya (`/en/nosotros`).
 */
async function translatedRoute(locale: Locale, path: string): Promise<string | null> {
  for (const other of routing.locales) {
    if (other === locale) continue;
    const loaded = await loadCmsPage(other, path);
    if (loaded.kind !== 'page') continue;
    const target = translationPath(locale, path, loaded.page.alternates);
    if (target) return target;
  }
  return null;
}

/**
 * Ruta del builder: la página, o la redirección (301/308 permanente, 302/307 temporal), o la traducción si la ruta es de
 * otro idioma (temporal: la ruta podría crearse después en este idioma), o la 404 (que se reporta de mejor esfuerzo al
 * monitor de 404 antes de responder). Si la API no responde, 404.
 */
export async function requireCmsPage(
  locale: Locale,
  path: string,
): Promise<LoadedCmsPage & { kind: 'page' }> {
  const loaded = await loadCmsPage(locale, path);
  if (loaded.kind === 'page') return loaded;
  if (loaded.kind === 'redirect' && loaded.to) {
    if (loaded.status === 301 || loaded.status === 308) permanentRedirect(loaded.to);
    redirect(loaded.to);
  }
  if (loaded.kind === 'not_found') {
    const translation = await translatedRoute(locale, path);
    if (translation) redirect(translation);
  }
  if (loaded.kind === 'not_found' || loaded.kind === 'redirect') {
    const referrer = (await headers()).get('referer');
    await reportNotFound({ path: publicPath(locale, path), locale, referrer });
  }
  notFound();
}

/**
 * Metadatos de una página del CMS (SEO resuelto por la API); la vista previa nunca se indexa.
 *
 * La portada y las páginas en código editables (`editablePaths`) existen siempre en los dos idiomas: si el builder solo
 * tiene una traducción, el otro idioma pinta la página en código en la misma ruta. Esa pareja va también en el hreflang
 * (si no, la versión del builder anunciaría un solo idioma y la de código dos, y no serían recíprocas).
 */
export function cmsMetadata(loaded: LoadedCmsPage & { kind: 'page' }): Metadata {
  const metadata = seoMetadata(loaded.page.seo);
  const { path } = loaded.page;
  const overridesCode = path === '/' || EDITABLE_PATHS.has(path);
  const languages = overridesCode
    ? withCodeAlternates(loaded.page.locale, path, metadata.alternates?.languages)
    : null;
  return {
    ...metadata,
    ...(languages ? { alternates: { ...metadata.alternates, languages } } : {}),
    ...(loaded.preview ? { robots: { index: false, follow: false } } : {}),
  };
}

/** Idiomas del hreflang de la API, completados con la página en código del mismo camino; `x-default` al idioma base. */
function withCodeAlternates(
  locale: Locale,
  path: string,
  fromApi: Record<string, unknown> | undefined,
): Record<string, string> {
  const code = pageAlternates(locale, () => (path === '/' ? '' : path)).languages;
  const api = Object.fromEntries(
    Object.entries(fromApi ?? {}).filter(
      (entry): entry is [string, string] =>
        entry[0] !== 'x-default' && typeof entry[1] === 'string',
    ),
  );
  const languages: Record<string, string> = { ...code, ...api };
  languages['x-default'] = languages[routing.defaultLocale] ?? code['x-default'];
  return languages;
}
