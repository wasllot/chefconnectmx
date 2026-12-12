import type { SeoDocument } from './document';

/**
 * Extracto de una página para `%%excerpt%%` (igual que la API: el primer texto de prosa con al menos 8 palabras,
 * recortado a 160 caracteres en un límite de palabra; si no hay ninguno, el primer texto).
 */
export function excerptOf(doc: Pick<SeoDocument, 'blocks'>, max = 160): string {
  let fallback = '';
  for (const block of doc.blocks) {
    if (block.kind === 'heading') continue;
    const text = block.text.replace(/\s+/g, ' ').trim();
    if (!text) continue;
    if (text.split(' ').length >= 8) return truncate(text, max);
    if (!fallback) fallback = text;
  }
  return truncate(fallback, max);
}

function truncate(text: string, max: number): string {
  if (text.length <= max) return text;
  const cut = text.slice(0, max);
  const space = cut.lastIndexOf(' ');
  return `${(space > max * 0.6 ? cut.slice(0, space) : cut).replace(/[\s,;:.]+$/, '')}…`;
}
