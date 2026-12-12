import type { Locale } from '@/domain/shared/types';

/**
 * Conteo de sílabas por reglas, para los índices de legibilidad. No es un silabeador ortográfico completo: cuenta
 * núcleos vocálicos, que es lo que piden las fórmulas.
 */
export function countSyllables(word: string, locale: Locale): number {
  return locale === 'es' ? syllablesEs(word) : syllablesEn(word);
}

// Vocales fuertes del español (a, e, o) y débiles con tilde (í, ú), que rompen el diptongo (hiato: «día», «país»).
const STRONG_ES = new Set(['a', 'e', 'o', 'á', 'é', 'ó', 'í', 'ú', 'à', 'è', 'ò']);
const WEAK_ES = new Set(['i', 'u', 'ü', 'ï']);
/** Débiles con tilde: con cualquier vocal al lado forman hiato («fri-í-si-mo», «hu-í»). */
const ACCENTED_WEAK_ES = new Set(['í', 'ú']);

/**
 * Español: cada grupo de vocales que forma diptongo o triptongo es una sílaba.
 *  - fuerte + fuerte (a, e, o) → hiato: dos sílabas («le-er», «po-e-ta»);
 *  - débil con tilde (í, ú) junto a otra vocal → hiato («dí-a», «ba-úl»);
 *  - fuerte + débil, débil + fuerte o dos débiles distintas → diptongo («cie-lo», «ciu-dad»);
 *  - la «h» entre vocales no impide el diptongo («prohi-bir»);
 *  - la «y» final o sola es vocal («hoy», «muy», «y»); en otra posición es consonante («ma-yo»).
 * La «u» muda de «que, qui, gue, gui» forma grupo con la vocal siguiente, así que no altera el conteo.
 */
function syllablesEs(raw: string): number {
  const word = raw.toLowerCase();
  const chars = [...word];
  const kindAt = (i: number): 'strong' | 'weak' | null => {
    const c = chars[i]!;
    if (STRONG_ES.has(c)) return 'strong';
    if (WEAK_ES.has(c)) return 'weak';
    if (c === 'y') {
      const last = i === chars.length - 1;
      if (chars.length === 1) return 'strong';
      return last && i > 0 ? 'weak' : null;
    }
    return null;
  };

  let count = 0;
  let previous: { readonly kind: 'strong' | 'weak'; readonly char: string } | null = null;
  for (let i = 0; i < chars.length; i++) {
    const c = chars[i]!;
    // «h» intercalada entre vocales: transparente para el diptongo.
    if (c === 'h' && previous && i + 1 < chars.length && kindAt(i + 1) !== null) continue;
    const kind = kindAt(i);
    if (kind === null) {
      previous = null;
      continue;
    }
    if (previous === null) count++;
    else if (ACCENTED_WEAK_ES.has(c) || ACCENTED_WEAK_ES.has(previous.char)) count++;
    else if (previous.kind === 'strong' && kind === 'strong') count++;
    else if (previous.kind === 'weak' && kind === 'weak' && previous.char === c) count++;
    previous = { kind, char: c };
  }
  return Math.max(1, count);
}

/**
 * Inglés (heurística): grupos de vocales (a, e, i, o, u, y), menos la «e» muda final (salvo «-le» tras consonante) y
 * las terminaciones «-es»/«-ed» que no suenan; más los grupos que suelen ser dos sílabas («-ia», «-io», «-iu», «-uo»),
 * salvo en «-tion», «-sion», «-cial»…
 */
function syllablesEn(raw: string): number {
  // La «y» inicial es consonante («yellow», «young») y la «u» de «qu» también («quality»).
  const word = raw
    .toLowerCase()
    .replace(/[^a-z]/g, '')
    .replace(/^y/, '')
    .replace(/qu/g, 'q');
  if (!word) return 1;
  if (word.length <= 3) return 1;

  let count = (word.match(/[aeiouy]+/g) ?? []).length;

  if (/[^aeiouy]e$/.test(word) && !/[^aeiouy]le$/.test(word))
    count--; // «make», «stone» (pero «table»)
  else if (/[^aeiouy](?:es|ed)$/.test(word)) {
    // «-es» suena tras s, x, z, ch, sh, ce, ge; «-ed» suena tras t y d.
    const audibleEs = /(?:[sxz]|ch|sh|[cg])es$/.test(word);
    const audibleEd = /[td]ed$/.test(word);
    if ((word.endsWith('es') && !audibleEs) || (word.endsWith('ed') && !audibleEd)) count--;
  }

  // Grupos de dos vocales que se pronuncian por separado.
  count += (word.match(/(?:ia|io|iu|uo)/g) ?? []).length;
  count -= (word.match(/(?:tion|sion|cial|tial|cious|tious|geous)/g) ?? []).length; // «-tion»: una sílaba
  return Math.max(1, count);
}
