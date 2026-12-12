import type { Locale } from '@/domain/shared/types';
import {
  BE_FORMS_EN,
  IRREGULAR_PARTICIPLES_EN,
  IRREGULAR_PARTICIPLE_FORMS_ES,
  NON_PASSIVE_ED_EN,
  SER_FORMS_ES,
  TRANSITION_WORDS,
} from './language';
import type { Paper, Sentence } from './paper';
import { percent, result } from './result';
import { countSyllables } from './syllables';
import { words } from './text';
import type { CheckResult } from './types';

/**
 * Las 8 comprobaciones de legibilidad. Umbrales de partida en docs/research/03 §3.5.3; lista final en
 * docs/SEO-ANALISIS.md.
 */

type Check = (paper: Paper, locale: Locale) => CheckResult | null;

/** Palabras por encima de las cuales una oración es larga. */
export const LONG_SENTENCE_WORDS: Readonly<Record<Locale, number>> = { es: 25, en: 20 };
/** Texto mínimo para que la legibilidad signifique algo. */
export const MIN_WORDS_FOR_READABILITY = 50;

// 1 · Facilidad de lectura -----------------------------------------------------------------------------------------

/**
 * Índice de facilidad de lectura (0–100, más alto = más fácil):
 *  - español: Szigriszt-Pazos (escala INFLESZ) = 206.835 − 62.3 · (sílabas / palabras) − (palabras / oraciones);
 *  - inglés: Flesch = 206.835 − 1.015 · (palabras / oraciones) − 84.6 · (sílabas / palabras).
 */
export function readingEaseScore(
  text: readonly Sentence[],
  locale: Locale,
): { readonly score: number; readonly words: number } {
  const allWords = text.flatMap((sentence) => words(sentence.text));
  if (allWords.length === 0 || text.length === 0) return { score: 0, words: 0 };
  const syllables = allWords.reduce((sum, word) => sum + countSyllables(word, locale), 0);
  const perWord = syllables / allWords.length;
  const perSentence = allWords.length / text.length;
  const raw =
    locale === 'es'
      ? 206.835 - 62.3 * perWord - perSentence
      : 206.835 - 1.015 * perSentence - 84.6 * perWord;
  return { score: Math.round(Math.min(100, Math.max(0, raw)) * 10) / 10, words: allWords.length };
}

/** Banda descriptiva del índice (INFLESZ en español; escala de Flesch en inglés). */
export function readingEaseLevel(score: number, locale: Locale): string {
  if (locale === 'es') {
    if (score < 40) return 'veryHard';
    if (score < 55) return 'hard';
    if (score < 65) return 'normal';
    if (score < 80) return 'easy';
    return 'veryEasy';
  }
  if (score < 30) return 'veryHard';
  if (score < 50) return 'hard';
  if (score < 60) return 'fairlyHard';
  if (score < 70) return 'normal';
  if (score < 80) return 'fairlyEasy';
  if (score < 90) return 'easy';
  return 'veryEasy';
}

const readingEase: Check = (paper, locale) => {
  if (paper.bodyWordCount < MIN_WORDS_FOR_READABILITY) {
    return result('readingEase', 'improvable', 'notEnoughText', {
      count: paper.bodyWordCount,
      min: MIN_WORDS_FOR_READABILITY,
    });
  }
  const { score } = readingEaseScore(paper.sentences, locale);
  const level = readingEaseLevel(score, locale);
  const formula = locale === 'es' ? 'inflesz' : 'flesch';
  const [good, fair] = locale === 'es' ? [55, 40] : [60, 50];
  const params = { score, level, formula };
  if (score >= good) return result('readingEase', 'good', 'good', params);
  if (score >= fair) return result('readingEase', 'improvable', 'fair', params);
  return result('readingEase', 'problem', 'hard', params);
};

// 2 · Oraciones largas ---------------------------------------------------------------------------------------------
const sentenceLength: Check = (paper, locale) => {
  if (paper.sentences.length === 0 || paper.bodyWordCount < MIN_WORDS_FOR_READABILITY) return null;
  const limit = LONG_SENTENCE_WORDS[locale];
  const long = paper.sentences.filter((sentence) => sentence.tokens.length > limit).length;
  const share = percent(long, paper.sentences.length);
  const params = { percent: share, count: long, limit };
  if (share <= 25) return result('sentenceLength', 'good', 'good', params);
  if (share <= 30) return result('sentenceLength', 'improvable', 'tooMany', params);
  return result('sentenceLength', 'problem', 'wayTooMany', params);
};

// 3 · Párrafos largos ----------------------------------------------------------------------------------------------
const paragraphLength: Check = (paper) => {
  const paragraphs = paper.body.filter((block) => block.kind !== 'listItem');
  if (paragraphs.length === 0) return null;
  const over150 = paragraphs.filter((block) => block.tokens.length > 150).length;
  const longest = Math.max(...paragraphs.map((block) => block.tokens.length));
  const params = { count: over150, longest };
  if (longest > 200) return result('paragraphLength', 'problem', 'tooLong', params);
  if (longest > 150) return result('paragraphLength', 'improvable', 'long', params);
  return result('paragraphLength', 'good', 'good', params);
};

// 4 · Distribución de subtítulos -----------------------------------------------------------------------------------
const subheadingDistribution: Check = (paper) => {
  const subheadings = paper.headings.filter((heading) => (heading.level ?? 1) >= 2);
  if (paper.bodyWordCount < MIN_WORDS_FOR_READABILITY) return null;
  if (paper.bodyWordCount <= 300) {
    return subheadings.length === 0
      ? result('subheadingDistribution', 'good', 'shortText')
      : result('subheadingDistribution', 'good', 'good');
  }
  if (subheadings.length === 0) {
    return result('subheadingDistribution', 'problem', 'none', { count: paper.bodyWordCount });
  }
  // Secciones: el texto antes del primer subtítulo y el que sigue a cada uno.
  const sections: number[] = [0];
  for (const block of paper.blocks) {
    if (block.kind === 'heading' && (block.level ?? 1) >= 2) sections.push(0);
    else if (block.kind !== 'heading') {
      const last = sections.length - 1;
      sections[last] = (sections[last] ?? 0) + block.tokens.length;
    }
  }
  const over300 = sections.filter((words) => words > 300).length;
  const longest = Math.max(...sections);
  const params = { count: over300, longest };
  if (longest > 350) return result('subheadingDistribution', 'problem', 'tooLong', params);
  if (longest > 300) return result('subheadingDistribution', 'improvable', 'long', params);
  return result('subheadingDistribution', 'good', 'good', params);
};

// 5 · Palabras de transición ---------------------------------------------------------------------------------------
const TRANSITIONS: Readonly<Record<Locale, readonly (readonly string[])[]>> = {
  es: TRANSITION_WORDS.es.map((phrase) => phrase.split(' ')),
  en: TRANSITION_WORDS.en.map((phrase) => phrase.split(' ')),
};

export function hasTransition(tokens: readonly string[], locale: Locale): boolean {
  return TRANSITIONS[locale].some((phrase) => {
    for (let i = 0; i + phrase.length <= tokens.length; i++) {
      if (phrase.every((word, j) => tokens[i + j] === word)) return true;
    }
    return false;
  });
}

const transitionWords: Check = (paper, locale) => {
  if (paper.bodyWordCount <= 200 || paper.sentences.length === 0) return null;
  const withTransition = paper.sentences.filter((sentence) =>
    hasTransition(sentence.tokens, locale),
  ).length;
  const share = percent(withTransition, paper.sentences.length);
  const params = { percent: share };
  if (share >= 30) return result('transitionWords', 'good', 'good', params);
  if (share >= 20) return result('transitionWords', 'improvable', 'few', params);
  return result('transitionWords', 'problem', 'tooFew', params);
};

// 6 · Voz pasiva ---------------------------------------------------------------------------------------------------
const PARTICIPLE_ES = /^[a-zñ]{2,}(?:ad|id)(?:o|a|os|as)$/;

/** ¿Es (probablemente) un participio del español? Regulares en -ado/-ido (y flexiones) e irregulares frecuentes. */
const isParticipleEs = (word: string): boolean =>
  PARTICIPLE_ES.test(word) || IRREGULAR_PARTICIPLE_FORMS_ES.has(word);

const isParticipleEn = (word: string): boolean =>
  IRREGULAR_PARTICIPLES_EN.has(word) ||
  (/^[a-z]{3,}ed$/.test(word) && !NON_PASSIVE_ED_EN.has(word));

/** Adverbios que pueden ir entre el auxiliar y el participio («fue cuidadosamente preparado», «was not made»). */
const isAdverb = (word: string, locale: Locale): boolean =>
  locale === 'es'
    ? /mente$/.test(word) ||
      ['muy', 'ya', 'no', 'siempre', 'nunca', 'tambien', 'bien', 'mal'].includes(word)
    : /ly$/.test(word) ||
      ['not', 'never', 'always', 'also', 'already', 'often', 'still', 'just'].includes(word);

/**
 * Pasiva perifrástica: «ser» + participio (español) o «be» + participio (inglés), con hasta dos adverbios en medio.
 * La pasiva refleja («se venden») no se cuenta: no es una construcción que conviene evitar.
 */
export function isPassive(tokens: readonly string[], locale: Locale): boolean {
  const auxiliaries = locale === 'es' ? SER_FORMS_ES : BE_FORMS_EN;
  const participle = locale === 'es' ? isParticipleEs : isParticipleEn;
  for (let i = 0; i < tokens.length; i++) {
    if (!auxiliaries.has(tokens[i]!)) continue;
    for (let j = i + 1; j <= i + 3 && j < tokens.length; j++) {
      const word = tokens[j]!;
      if (participle(word)) return true;
      if (!isAdverb(word, locale)) break;
    }
  }
  return false;
}

const passiveVoice: Check = (paper, locale) => {
  if (paper.sentences.length === 0 || paper.bodyWordCount < MIN_WORDS_FOR_READABILITY) return null;
  const passive = paper.sentences.filter((sentence) => isPassive(sentence.tokens, locale)).length;
  const share = percent(passive, paper.sentences.length);
  const params = { percent: share, count: passive };
  if (share <= 10) return result('passiveVoice', 'good', 'good', params);
  if (share <= 15) return result('passiveVoice', 'improvable', 'some', params);
  return result('passiveVoice', 'problem', 'tooMuch', params);
};

// 7 · Oraciones consecutivas que empiezan igual --------------------------------------------------------------------
/** Grupos de 3 o más oraciones seguidas (dentro de un mismo párrafo) que empiezan con la misma palabra. */
export function repeatedStarts(paper: Paper): ReadonlyArray<{ word: string; length: number }> {
  const groups: { word: string; length: number }[] = [];
  for (const block of paper.body) {
    if (block.kind === 'listItem') continue;
    let run: { word: string; length: number } | null = null;
    for (const sentence of block.sentences) {
      const first = sentence.tokens[0] ?? '';
      if (run && first && first === run.word) run.length++;
      else {
        if (run && run.length >= 3) groups.push(run);
        run = first ? { word: first, length: 1 } : null;
      }
    }
    if (run && run.length >= 3) groups.push(run);
  }
  return groups;
}

const consecutiveSentences: Check = (paper) => {
  if (paper.sentences.length < 3) return null;
  const groups = repeatedStarts(paper);
  if (groups.length === 0) return result('consecutiveSentences', 'good', 'good');
  return result('consecutiveSentences', 'problem', 'repeated', {
    count: groups.length,
    word: groups[0]!.word,
  });
};

// 8 · Variedad en la longitud de las oraciones ---------------------------------------------------------------------
/** Coeficiente de variación (desviación estándar ÷ media) de la longitud de las oraciones, en %. */
export function sentenceLengthVariation(list: readonly Sentence[]): number {
  const lengths = list.map((sentence) => sentence.tokens.length);
  const mean = lengths.reduce((sum, n) => sum + n, 0) / lengths.length;
  if (!mean) return 0;
  const variance = lengths.reduce((sum, n) => sum + (n - mean) ** 2, 0) / lengths.length;
  return Math.round((Math.sqrt(variance) / mean) * 1000) / 10;
}

const sentenceVariety: Check = (paper) => {
  if (paper.sentences.length < 5) return null;
  const variation = sentenceLengthVariation(paper.sentences);
  const params = { variation };
  if (variation >= 35) return result('sentenceVariety', 'good', 'good', params);
  if (variation >= 20) return result('sentenceVariety', 'improvable', 'low', params);
  return result('sentenceVariety', 'problem', 'monotonous', params);
};

/** Las 8 comprobaciones de legibilidad, en orden. */
export const READABILITY_CHECKS: readonly Check[] = [
  readingEase,
  sentenceLength,
  paragraphLength,
  subheadingDistribution,
  transitionWords,
  passiveVoice,
  consecutiveSentences,
  sentenceVariety,
];
