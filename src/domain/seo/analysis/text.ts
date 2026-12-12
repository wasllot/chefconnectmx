import type { Locale } from '@/domain/shared/types';
import { ABBREVIATIONS, isStopword } from './language';
import { fold } from './normalize';

export { fold } from './normalize';

const WORD = /[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/gu;

/** Palabras de un texto tal como aparecen (sin puntuación). Las palabras con guion o apóstrofo cuentan como una. */
export const words = (text: string): string[] => text.match(WORD) ?? [];

/** Palabras plegadas (para comparar). */
export const foldedWords = (text: string): string[] => words(fold(text));

export const countWords = (text: string): number => words(text).length;

/**
 * Divide un texto en oraciones: corta después de `.`, `!`, `?` o `…` seguidos de espacio y de algo que puede
 * empezar una oración (mayúscula, número, `¿`, `¡`, comillas) o del final, y en cada salto de línea. No corta tras
 * abreviaturas conocidas («Sr.», «p. ej.», «e.g.») ni en números decimales («3.5»).
 */
export function sentences(text: string): string[] {
  const out: string[] = [];
  for (const line of text.split(/\n+/)) {
    let start = 0;
    const boundary = /[.!?…]+["'»”)]*\s+(?=[\p{Lu}\p{N}¿¡"'«“(])/gu;
    let match: RegExpExecArray | null;
    while ((match = boundary.exec(line)) !== null) {
      const end = match.index + match[0].trimEnd().length;
      const candidate = line.slice(start, end);
      const lastWord = fold(
        candidate
          .replace(/[.!?…"'»”)]+$/u, '')
          .split(/\s+/)
          .pop() ?? '',
      );
      if (ABBREVIATIONS.has(lastWord.replace(/\./g, '')) && match[0].startsWith('.')) continue;
      if (candidate.trim()) out.push(candidate.trim());
      start = match.index + match[0].length;
    }
    const rest = line.slice(start).trim();
    if (rest) out.push(rest);
  }
  return out.filter((sentence) => words(sentence).length > 0);
}

/**
 * Formas con las que una palabra (ya plegada) se considera «la misma»: ella y sus singulares posibles. Así «postres»
 * coincide con «postre», «ciudades» con «ciudad», «luces» con «luz» y «dinners» con «dinner». Dos palabras coinciden
 * si comparten alguna forma.
 */
export function wordForms(word: string, locale: Locale): readonly string[] {
  const forms = [word];
  if (word.length <= 3 || !word.endsWith('s')) return forms;
  if (locale === 'es') {
    forms.push(word.slice(0, -1));
    if (word.endsWith('es')) forms.push(word.slice(0, -2));
    if (word.endsWith('ces')) forms.push(`${word.slice(0, -3)}z`);
  } else {
    if (word.endsWith("'s")) return [word, word.slice(0, -2)];
    if (word.endsWith('ss') || word.endsWith('us') || word.endsWith('is')) return forms;
    forms.push(word.slice(0, -1));
    if (word.endsWith('es')) forms.push(word.slice(0, -2));
    if (word.endsWith('ies')) forms.push(`${word.slice(0, -3)}y`);
  }
  return forms;
}

export const sameWord = (a: string, b: string, locale: Locale): boolean => {
  if (a === b) return true;
  const formsOfB = wordForms(b, locale);
  return wordForms(a, locale).some((form) => formsOfB.includes(form));
};

/** Frase clave preparada para buscarla. */
export interface Keyphrase {
  readonly raw: string;
  /** Entre comillas («…», "…", “…”): solo cuenta la frase exacta, en ese orden. */
  readonly exact: boolean;
  /** Todas sus palabras, plegadas. */
  readonly words: readonly string[];
  /** Palabras de contenido (sin palabras vacías); si todas son vacías, todas. */
  readonly content: readonly string[];
}

export function parseKeyphrase(raw: string | null | undefined, locale: Locale): Keyphrase | null {
  const trimmed = (raw ?? '').trim();
  if (!trimmed) return null;
  const quoted = /^["«“].+["»”]$/u.test(trimmed);
  const all = foldedWords(quoted ? trimmed.slice(1, -1) : trimmed);
  if (all.length === 0) return null;
  const content = all.filter((word) => !isStopword(word, locale));
  return { raw: trimmed, exact: quoted, words: all, content: content.length > 0 ? content : all };
}

/** Posición de la primera aparición de la frase completa (en orden) dentro de las palabras, o -1. */
export function findPhrase(
  tokens: readonly string[],
  keyphrase: Keyphrase,
  locale: Locale,
): number {
  const phrase = keyphrase.words;
  outer: for (let i = 0; i + phrase.length <= tokens.length; i++) {
    for (let j = 0; j < phrase.length; j++) {
      if (!sameWord(tokens[i + j]!, phrase[j]!, locale)) continue outer;
    }
    return i;
  }
  return -1;
}

/** Veces que aparece la frase completa (en orden, sin solaparse). */
export function countPhrase(
  tokens: readonly string[],
  keyphrase: Keyphrase,
  locale: Locale,
): number {
  let count = 0;
  let rest = tokens;
  for (;;) {
    const at = findPhrase(rest, keyphrase, locale);
    if (at < 0) return count;
    count++;
    rest = rest.slice(at + keyphrase.words.length);
  }
}

/** Cuántas palabras de contenido de la frase clave aparecen en las palabras dadas. */
export function contentWordsFound(
  tokens: readonly string[],
  keyphrase: Keyphrase,
  locale: Locale,
): number {
  return keyphrase.content.filter((word) => tokens.some((token) => sameWord(token, word, locale)))
    .length;
}

/**
 * ¿El texto (ya en palabras plegadas) «contiene» la frase clave? Si es exacta, la frase en orden; si no, todas sus
 * palabras de contenido en cualquier orden.
 */
export function containsKeyphrase(
  tokens: readonly string[],
  keyphrase: Keyphrase,
  locale: Locale,
): boolean {
  if (keyphrase.exact) return findPhrase(tokens, keyphrase, locale) >= 0;
  return contentWordsFound(tokens, keyphrase, locale) === keyphrase.content.length;
}

/**
 * Apariciones de la frase clave en un texto: con frase exacta, las veces que aparece; si no, el mínimo de
 * apariciones entre sus palabras de contenido (cada aparición necesita todas las palabras).
 */
export function keyphraseOccurrences(
  tokens: readonly string[],
  keyphrase: Keyphrase,
  locale: Locale,
): number {
  if (keyphrase.exact) return countPhrase(tokens, keyphrase, locale);
  return Math.min(
    ...keyphrase.content.map(
      (word) => tokens.filter((token) => sameWord(token, word, locale)).length,
    ),
  );
}
