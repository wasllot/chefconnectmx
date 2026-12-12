import sanitizeHtml from 'sanitize-html';
import type { Locale } from '@/domain/shared/types';
import { isSafeHref, localizeHref } from './paths';

/**
 * Saneado del texto enriquecido al pintar (la API ya lo saneó al guardar con HTMLPurifier; esto es la segunda barrera y
 * la que cubre lo que el editor muestra antes de guardar). Misma lista que docs/API-CMS.md §1.2: `p br strong b em i u s
 * sub sup a[href|title|target|rel] ul ol li h2–h6 blockquote code pre hr span`; enlaces https/mailto/tel/relativos y
 * `target=_blank` con `rel="noopener noreferrer"`.
 */
export const RICH_TEXT_TAGS = [
  'p',
  'br',
  'strong',
  'b',
  'em',
  'i',
  'u',
  's',
  'sub',
  'sup',
  'a',
  'ul',
  'ol',
  'li',
  'h2',
  'h3',
  'h4',
  'h5',
  'h6',
  'blockquote',
  'code',
  'pre',
  'hr',
  'span',
] as const;

function options(locale: Locale | null): sanitizeHtml.IOptions {
  return {
    allowedTags: [...RICH_TEXT_TAGS],
    allowedAttributes: { a: ['href', 'title', 'target', 'rel'] },
    allowedSchemes: ['https', 'mailto', 'tel'],
    allowedSchemesAppliedToAttributes: ['href'],
    allowProtocolRelative: false,
    disallowedTagsMode: 'discard',
    // Un `<h1>` del editor baja a `<h2>`: la página ya tiene su H1 (el héroe).
    transformTags: {
      h1: 'h2',
      a: (tagName, attribs) => {
        const href = attribs['href'] ?? '';
        const next: Record<string, string> = {};
        if (href && isSafeHref(href)) next['href'] = locale ? localizeHref(href, locale) : href;
        if (attribs['title']) next['title'] = attribs['title'];
        if (attribs['target'] === '_blank') {
          next['target'] = '_blank';
          next['rel'] = 'noopener noreferrer';
        } else if (attribs['rel']) {
          next['rel'] = attribs['rel'];
        }
        return { tagName, attribs: next };
      },
    },
  };
}

/**
 * HTML seguro para `dangerouslySetInnerHTML`. Con `locale`, las rutas del sitio de los enlaces reciben el prefijo del
 * idioma visitado (`/how-it-works` → `/es/how-it-works`).
 */
export function sanitizeRichText(html: string, locale: Locale | null = null): string {
  if (!html) return '';
  return sanitizeHtml(html, options(locale)).trim();
}

const ENTITIES: Readonly<Record<string, string>> = {
  amp: '&',
  lt: '<',
  gt: '>',
  quot: '"',
  apos: "'",
  nbsp: ' ',
};

/** Decodifica las entidades HTML comunes (las que deja el saneado). */
export function decodeEntities(text: string): string {
  return text.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (match, entity: string) => {
    if (entity[0] === '#') {
      const code =
        entity[1] === 'x' || entity[1] === 'X'
          ? Number.parseInt(entity.slice(2), 16)
          : Number.parseInt(entity.slice(1), 10);
      return Number.isFinite(code) && code > 0 && code < 0x110000
        ? String.fromCodePoint(code)
        : match;
    }
    return ENTITIES[entity.toLowerCase()] ?? match;
  });
}

const BLOCK_END = /<\/(p|li|h[1-6]|blockquote|pre)>|<br\s*\/?>/gi;

/**
 * Texto plano de un HTML (SEO, datos estructurados `FAQPage`): los párrafos quedan separados por una línea en blanco.
 */
export function htmlToText(html: string): string {
  if (!html) return '';
  const withBreaks = html.replace(BLOCK_END, (tag) => `${tag}\n\n`);
  const text = sanitizeHtml(withBreaks, { allowedTags: [], allowedAttributes: {} });
  return decodeEntities(text)
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.replace(/\s+/g, ' ').trim())
    .filter(Boolean)
    .join('\n\n');
}
