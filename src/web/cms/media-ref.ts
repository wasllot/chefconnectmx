import type { CmsGateway } from '@/application/ports/cms';
import type { CmsMediaAsset, CmsMediaRef, CmsPageVersion } from '@/application/read-models/cms';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { blocksOf, puckDataOf } from './content';

/** Medio del panel → referencia pública (lo que `resolve` trae en `page.media`), con los textos del idioma. */
export function mediaRefOf(asset: CmsMediaAsset, locale: Locale): CmsMediaRef {
  return {
    id: asset.id,
    path: asset.path,
    mime: asset.mime,
    width: asset.width,
    height: asset.height,
    alt: pickLocalized(asset.alt, locale) || null,
    caption: pickLocalized(asset.caption, locale) || null,
    focalX: asset.focalX,
    focalY: asset.focalY,
    dominantColor: asset.dominantColor,
    variants: asset.variants,
  };
}

/** Ids de los medios (`mediaId`) que usa un contenido, sin repetir. */
export function mediaIdsOf(value: unknown, ids = new Set<string>()): Set<string> {
  if (Array.isArray(value)) value.forEach((item) => mediaIdsOf(item, ids));
  else if (value && typeof value === 'object') {
    for (const [key, child] of Object.entries(value)) {
      if (key === 'mediaId' && typeof child === 'string' && child) ids.add(child);
      else mediaIdsOf(child, ids);
    }
  }
  return ids;
}

/** Medios del contenido de una versión (para pintar el lienzo del editor con las fotos reales). */
export async function mediaRefsFor(
  cms: CmsGateway,
  version: CmsPageVersion | null,
  locale: Locale,
): Promise<Record<string, CmsMediaRef>> {
  if (!version) return {};
  const ids = [...mediaIdsOf(blocksOf(puckDataOf(version.content)))].slice(0, 100);
  const assets = await Promise.all(ids.map((id) => cms.getMedia(id)));
  return Object.fromEntries(
    assets.flatMap((asset) => (asset ? [[asset.id, mediaRefOf(asset, locale)] as const] : [])),
  );
}
