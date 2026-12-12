import 'server-only';
import { randomUUID } from 'node:crypto';
import type { CmsBlockData, JsonValue } from '@/application/read-models/cms';
import type { FaqItem } from '@/components/sections/types';
import type { PhotoKey } from '@/components/site/photos';
import type { BlockProps, CmsBlockType, CmsImage } from '../blocks';

/**
 * Piezas para armar el `Data` de Puck equivalente a una página en código («Crear desde el diseño actual»): mismos textos
 * (los mensajes y las cifras de las reglas) y mismas fotos del registro de la marca.
 */

/** Bloque con id propio (Puck exige ids únicos). */
export function block<T extends CmsBlockType>(
  type: T,
  props: Omit<BlockProps<T>, 'id'>,
): CmsBlockData {
  const id = `${type}-${randomUUID().slice(0, 8)}`;
  return { type, props: { ...(props as Record<string, JsonValue>), id } };
}

/** Foto del registro de la marca con su texto alternativo. */
export const brandImage = (photo: PhotoKey, alt: string): NonNullable<CmsImage> => ({
  mediaId: null,
  photo,
  alt,
});

export const link = (label: string, href: string) => ({ label, href });

const escapeHtml = (text: string): string =>
  text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

/** Texto plano (párrafos separados por línea en blanco) → HTML del texto enriquecido. */
export const paragraphsHtml = (text: string): string =>
  text
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean)
    .map((paragraph) => `<p>${escapeHtml(paragraph)}</p>`)
    .join('');

/** Subtítulo dentro del texto enriquecido. */
export const headingHtml = (text: string): string => `<h3>${escapeHtml(text)}</h3>`;

/** Elementos de una lista `«cuándo» — «qué»` en HTML (tablas del código pasadas a texto enriquecido). */
export const pairsHtml = (rows: ReadonlyArray<{ term: string; detail: string }>): string =>
  `<ul>${rows
    .map((row) => `<li><strong>${escapeHtml(row.term)}</strong> — ${escapeHtml(row.detail)}</li>`)
    .join('')}</ul>`;

/** Preguntas del código (texto plano) → elementos del bloque `Faq` (respuesta en HTML). */
export const faqItems = (items: readonly FaqItem[]) =>
  items.map((item) => ({ question: item.question, answer: paragraphsHtml(item.answer) }));
