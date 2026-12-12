import type { SeoDocument, SeoTextBlock } from '../document';
import { foldedWords, sentences } from './text';

/** Una oración del cuerpo, ya en palabras plegadas. */
export interface Sentence {
  readonly text: string;
  readonly tokens: readonly string[];
}

/** Un bloque de texto del documento con sus palabras y oraciones ya calculadas. */
export interface PaperBlock {
  readonly kind: SeoTextBlock['kind'];
  /** Solo en encabezados. */
  readonly level: number | null;
  readonly text: string;
  readonly tokens: readonly string[];
  readonly sentences: readonly Sentence[];
}

/**
 * El documento preparado una sola vez para todas las comprobaciones: bloques con sus palabras y oraciones, conteos y
 * la ruta en palabras.
 */
export interface Paper {
  readonly doc: SeoDocument;
  readonly blocks: readonly PaperBlock[];
  /** Encabezados (H1–H6). */
  readonly headings: readonly PaperBlock[];
  /** Párrafos, elementos de lista y citas (lo que no es encabezado). */
  readonly body: readonly PaperBlock[];
  /** Oraciones del cuerpo (sin encabezados), en orden. */
  readonly sentences: readonly Sentence[];
  /** Palabras de todo el texto (encabezados incluidos). */
  readonly wordCount: number;
  /** Palabras del cuerpo (sin encabezados). */
  readonly bodyWordCount: number;
  /** Todas las palabras plegadas del texto, en orden. */
  readonly tokens: readonly string[];
  /** Primer párrafo del cuerpo (la «introducción»), o `null`. */
  readonly introduction: PaperBlock | null;
  /** Ruta sin el prefijo de idioma, en palabras (`/es/chef-privado-sayulita` → `chef privado sayulita`). */
  readonly slugTokens: readonly string[];
  /** Ruta sin el prefijo de idioma (`/chef-privado-sayulita`, `/` en la portada). */
  readonly slugPath: string;
}

/** Ruta pública sin el prefijo de idioma. */
export function pathWithoutLocale(path: string): string {
  const clean = (path.split(/[?#]/)[0] ?? '/').replace(/\/+$/, '') || '/';
  const stripped = clean.replace(/^\/(es|en)(?=\/|$)/, '');
  return stripped === '' ? '/' : stripped;
}

export function buildPaper(doc: SeoDocument): Paper {
  const blocks: PaperBlock[] = doc.blocks
    .map((block) => ({ ...block, text: block.text.replace(/\s+/g, ' ').trim() }))
    .filter((block) => block.text !== '')
    .map((block) => {
      const blockSentences =
        block.kind === 'heading'
          ? [{ text: block.text, tokens: foldedWords(block.text) }]
          : sentences(block.text).map((text) => ({ text, tokens: foldedWords(text) }));
      return {
        kind: block.kind,
        level: block.kind === 'heading' ? block.level : null,
        text: block.text,
        tokens: foldedWords(block.text),
        sentences: blockSentences,
      };
    });
  const headings = blocks.filter((block) => block.kind === 'heading');
  const body = blocks.filter((block) => block.kind !== 'heading');
  const slugPath = pathWithoutLocale(doc.path);

  return {
    doc,
    blocks,
    headings,
    body,
    sentences: body.flatMap((block) => block.sentences),
    wordCount: blocks.reduce((sum, block) => sum + block.tokens.length, 0),
    bodyWordCount: body.reduce((sum, block) => sum + block.tokens.length, 0),
    tokens: blocks.flatMap((block) => block.tokens),
    introduction: body.find((block) => block.kind === 'paragraph') ?? body[0] ?? null,
    slugTokens: slugPath === '/' ? [] : foldedWords(slugPath.replace(/[/_-]+/g, ' ')),
    slugPath,
  };
}
