import type { CmsMediaRef, CmsMediaVariant } from '@/application/read-models/cms';
import type { ImageRef } from '@/components/sections';
import { PHOTOS } from '@/components/site/photos';
import type { Locale } from '@/domain/shared/types';
import { isBrandPhotoKey, type CmsImage } from '@/web/cms/blocks';
import type { BlockContext } from './context';

/** Ancho que se busca según el uso: a sangre (héroe, banda), grande (texto e imagen) o mediano (tarjetas, galería). */
const TARGET = { full: 2400, large: 1600, medium: 1024 } as const;
export type ImageSize = keyof typeof TARGET;

/**
 * El derivado WebP más chico que cubre el ancho buscado (la API genera 640/1024/1600/2400 sin ampliar nunca); si ninguno
 * llega, el más grande; sin derivados, el original.
 */
export function pickVariant(ref: CmsMediaRef, size: ImageSize): string {
  const variants = [...ref.variants].sort((a, b) => a.width - b.width);
  const fits = variants.find((variant: CmsMediaVariant) => variant.width >= TARGET[size]);
  return (fits ?? variants.at(-1))?.path ?? ref.path;
}

/**
 * Texto de la biblioteca en el idioma de la página. El adaptador ya lo entrega como texto, pero la API lo da por idioma
 * (`{ es, en }`): se acepta también esa forma para que un `[object Object]` nunca llegue a un `alt`.
 */
function libraryText(value: unknown, locale: Locale): string {
  if (typeof value === 'string') return value;
  if (typeof value !== 'object' || value === null) return '';
  const texts = value as Partial<Record<Locale, unknown>>;
  const preferred = texts[locale];
  const other = texts[locale === 'es' ? 'en' : 'es'];
  if (typeof preferred === 'string' && preferred.trim()) return preferred;
  return typeof other === 'string' ? other : '';
}

/** URL pública de un medio por su ruta relativa. */
export const mediaSrc = (base: string | null, path: string): string | null =>
  base ? `${base.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}` : null;

/**
 * Imagen del contenido → `ImageRef` de las secciones. Una foto propia de la marca, un medio de la biblioteca (con su punto
 * focal y el texto alternativo del bloque o, si está vacío, el de la biblioteca) o `null` (la sección usa el marco de marca).
 */
export function resolveImage(
  value: CmsImage | undefined,
  ctx: Pick<BlockContext, 'media' | 'mediaBaseUrl' | 'locale'>,
  size: ImageSize = 'large',
): ImageRef | null {
  if (!value) return null;
  if (isBrandPhotoKey(value.photo)) {
    const brand = PHOTOS[value.photo];
    return { src: brand.src, position: brand.position, alt: value.alt ?? '' };
  }
  if (!value.mediaId) return null;
  const ref = ctx.media[value.mediaId];
  if (!ref || !ref.mime.startsWith('image/')) return null;
  const src = mediaSrc(ctx.mediaBaseUrl, pickVariant(ref, size));
  if (!src) return null;
  const alt = value.alt?.trim() ? value.alt : libraryText(ref.alt, ctx.locale);
  return {
    src,
    alt,
    ...(ref.focalX !== null && ref.focalY !== null
      ? { position: `${ref.focalX}% ${ref.focalY}%` }
      : {}),
  };
}
