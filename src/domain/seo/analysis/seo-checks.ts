import type { Locale } from '@/domain/shared/types';
import { TITLE_MAX_WIDTH_PX, textWidth } from '../pixel-width';
import { isStopword } from './language';
import type { Paper } from './paper';
import { percent, result } from './result';
import {
  containsKeyphrase,
  contentWordsFound,
  findPhrase,
  foldedWords,
  keyphraseOccurrences,
  parseKeyphrase,
  sentences,
  type Keyphrase,
} from './text';
import type { AnalysisContext, CheckResult } from './types';

/**
 * Las 22 comprobaciones SEO. Umbrales de partida en docs/research/03 §3.5.3 (convenciones de la industria, no reglas de
 * Google); la lista final y sus variantes están documentadas en docs/SEO-ANALISIS.md. Cada una devuelve `null` cuando
 * no aplica (por ejemplo, sin frase clave o sin imágenes): así no castiga ni premia.
 */

export interface SeoCheckInput {
  readonly paper: Paper;
  readonly locale: Locale;
  readonly keyphrase: Keyphrase | null;
  readonly context: AnalysisContext;
}

type Check = (input: SeoCheckInput) => CheckResult | null;

/** Límites de la meta descripción (caracteres). */
export const META_DESCRIPTION_MIN = 120;
export const META_DESCRIPTION_MAX = 156;
/** Ancho bajo el cual el título desaprovecha espacio en el resultado. */
export const TITLE_MIN_WIDTH_PX = 300;
/** Palabras mínimas del texto (normal y piedra angular). */
export const TEXT_MIN_WORDS = 300;
export const TEXT_MIN_WORDS_CORNERSTONE = 900;
/** Ruta máxima recomendada (caracteres sin el idioma) y palabras por segmento. */
export const SLUG_MAX_LENGTH = 75;
export const SLUG_MAX_WORDS = 6;

// 1 ---------------------------------------------------------------------------------------------------------------
const keyphraseLength: Check = ({ keyphrase }) => {
  if (!keyphrase) return result('keyphraseLength', 'problem', 'missing');
  const count = keyphrase.content.length;
  if (count <= 4) return result('keyphraseLength', 'good', 'good', { count });
  if (count <= 8) return result('keyphraseLength', 'improvable', 'long', { count });
  return result('keyphraseLength', 'problem', 'tooLong', { count });
};

// 2 ---------------------------------------------------------------------------------------------------------------
const keyphraseInTitle: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase) return null;
  const tokens = foldedWords(paper.doc.seoTitle);
  if (tokens.length === 0) return result('keyphraseInTitle', 'problem', 'noTitle');
  const at = findPhrase(tokens, keyphrase, locale);
  if (at >= 0) {
    const onlyStopwordsBefore = tokens.slice(0, at).every((word) => isStopword(word, locale));
    return onlyStopwordsBefore
      ? result('keyphraseInTitle', 'good', 'atStart')
      : result('keyphraseInTitle', 'improvable', 'notAtStart');
  }
  if (!keyphrase.exact && containsKeyphrase(tokens, keyphrase, locale)) {
    return result('keyphraseInTitle', 'improvable', 'partial');
  }
  return result('keyphraseInTitle', 'problem', 'missing');
};

// 3 ---------------------------------------------------------------------------------------------------------------
const keyphraseInMetaDescription: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase) return null;
  const description = paper.doc.metaDescription.trim();
  if (!description) return result('keyphraseInMetaDescription', 'problem', 'noDescription');
  const count = sentences(description).reduce(
    (sum, sentence) => sum + keyphraseOccurrences(foldedWords(sentence), keyphrase, locale),
    0,
  );
  if (count === 0) return result('keyphraseInMetaDescription', 'problem', 'missing');
  if (count <= 2) return result('keyphraseInMetaDescription', 'good', 'good', { count });
  return result('keyphraseInMetaDescription', 'improvable', 'tooMany', { count });
};

// 4 ---------------------------------------------------------------------------------------------------------------
const keyphraseInSlug: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase || paper.slugPath === '/') return null;
  const total = keyphrase.content.length;
  const found = contentWordsFound(paper.slugTokens, keyphrase, locale);
  const good = total <= 2 ? found === total : found > total / 2;
  if (good) return result('keyphraseInSlug', 'good', 'good');
  if (found > 0) return result('keyphraseInSlug', 'improvable', 'partial', { found, total });
  return result('keyphraseInSlug', 'problem', 'missing');
};

// 5 ---------------------------------------------------------------------------------------------------------------
const keyphraseInIntroduction: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase || paper.body.length === 0) return null;
  const intro = paper.introduction;
  if (!intro) return null;
  if (intro.sentences.some((sentence) => containsKeyphrase(sentence.tokens, keyphrase, locale))) {
    return result('keyphraseInIntroduction', 'good', 'good');
  }
  if (containsKeyphrase(intro.tokens, keyphrase, locale)) {
    return result('keyphraseInIntroduction', 'improvable', 'notInOneSentence');
  }
  return result('keyphraseInIntroduction', 'problem', 'missing');
};

// 6 ---------------------------------------------------------------------------------------------------------------
const keyphraseInH1: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase) return null;
  const h1 = paper.headings.filter((heading) => heading.level === 1);
  if (h1.length === 0) return null; // lo cubre «un solo H1»
  if (h1.some((heading) => containsKeyphrase(heading.tokens, keyphrase, locale))) {
    return result('keyphraseInH1', 'good', 'good');
  }
  if (h1.some((heading) => contentWordsFound(heading.tokens, keyphrase, locale) > 0)) {
    return result('keyphraseInH1', 'improvable', 'partial');
  }
  return result('keyphraseInH1', 'problem', 'missing');
};

// 7 ---------------------------------------------------------------------------------------------------------------
/** Un subtítulo «refleja el tema» si trae todas las palabras de contenido (frases de 1–2) o más de la mitad. */
function reflectsTopic(tokens: readonly string[], keyphrase: Keyphrase, locale: Locale): boolean {
  if (keyphrase.exact) return findPhrase(tokens, keyphrase, locale) >= 0;
  const total = keyphrase.content.length;
  const found = contentWordsFound(tokens, keyphrase, locale);
  return total <= 2 ? found === total : found > total / 2;
}

const keyphraseInSubheadings: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase) return null;
  const subheadings = paper.headings.filter(
    (heading) => heading.level === 2 || heading.level === 3,
  );
  if (subheadings.length === 0) return null; // lo cubre «distribución de subtítulos»
  const reflecting = subheadings.filter((heading) =>
    reflectsTopic(heading.tokens, keyphrase, locale),
  ).length;
  const share = percent(reflecting, subheadings.length);
  const params = { reflecting, total: subheadings.length, percent: share };
  if (reflecting === 0) return result('keyphraseInSubheadings', 'problem', 'none', params);
  if (subheadings.length <= 2) return result('keyphraseInSubheadings', 'good', 'good', params);
  if (share < 30) return result('keyphraseInSubheadings', 'improvable', 'tooFew', params);
  if (share > 75) return result('keyphraseInSubheadings', 'improvable', 'tooMany', params);
  return result('keyphraseInSubheadings', 'good', 'good', params);
};

// 8 ---------------------------------------------------------------------------------------------------------------
const keyphraseDensity: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase || paper.wordCount < 50) return null;
  const count = paper.blocks.reduce(
    (sum, block) =>
      sum +
      block.sentences.reduce(
        (inner, sentence) => inner + keyphraseOccurrences(sentence.tokens, keyphrase, locale),
        0,
      ),
    0,
  );
  const density = percent(count, paper.wordCount);
  const params = { count, density, words: paper.wordCount };
  if (count === 0) return result('keyphraseDensity', 'problem', 'none', params);
  if (paper.wordCount < 100) {
    return count <= 2
      ? result('keyphraseDensity', 'good', 'good', params)
      : result('keyphraseDensity', 'improvable', 'tooHigh', params);
  }
  if (density < 0.5) return result('keyphraseDensity', 'improvable', 'tooLow', params);
  if (density <= 3) return result('keyphraseDensity', 'good', 'good', params);
  if (density <= 4) return result('keyphraseDensity', 'improvable', 'tooHigh', params);
  return result('keyphraseDensity', 'problem', 'wayTooHigh', params);
};

// 9 ---------------------------------------------------------------------------------------------------------------
const keyphraseInImageAlt: Check = ({ paper, keyphrase, locale }) => {
  if (!keyphrase || paper.doc.images.length === 0) return null;
  const alts = paper.doc.images.map((image) => foldedWords(image.alt));
  const stuffed = alts.some((tokens) => keyphraseOccurrences(tokens, keyphrase, locale) >= 3);
  if (stuffed) return result('keyphraseInImageAlt', 'problem', 'stuffed');
  const withKeyphrase = alts.filter((tokens) => reflectsTopic(tokens, keyphrase, locale)).length;
  const params = { count: withKeyphrase, total: alts.length };
  if (withKeyphrase === 0) return result('keyphraseInImageAlt', 'problem', 'missing', params);
  return result('keyphraseInImageAlt', 'good', 'good', params);
};

// 10 --------------------------------------------------------------------------------------------------------------
const keyphraseUsedBefore: Check = ({ keyphrase, context }) => {
  const usedBy = context.keyphraseUsedBy;
  if (!keyphrase || usedBy === null || usedBy === undefined) return null;
  if (usedBy === 0) return result('keyphraseUsedBefore', 'good', 'good');
  if (usedBy === 1) return result('keyphraseUsedBefore', 'improvable', 'once');
  return result('keyphraseUsedBefore', 'problem', 'many', { count: usedBy });
};

// 11 --------------------------------------------------------------------------------------------------------------
const relatedKeyphrases: Check = ({ paper, locale }) => {
  const related = paper.doc.relatedKeyphrases
    .map((raw) => parseKeyphrase(raw, locale))
    .filter((parsed): parsed is Keyphrase => parsed !== null);
  if (related.length === 0 || paper.wordCount === 0) return null;
  const found = related.filter((phrase) =>
    paper.blocks.some((block) =>
      block.sentences.some((sentence) => containsKeyphrase(sentence.tokens, phrase, locale)),
    ),
  ).length;
  const params = { found, total: related.length };
  if (found === related.length) return result('relatedKeyphrases', 'good', 'good', params);
  if (found > 0) return result('relatedKeyphrases', 'improvable', 'some', params);
  return result('relatedKeyphrases', 'problem', 'none', params);
};

// 12 --------------------------------------------------------------------------------------------------------------
const textLength: Check = ({ paper }) => {
  const count = paper.wordCount;
  const cornerstone = paper.doc.cornerstone;
  const min = cornerstone ? TEXT_MIN_WORDS_CORNERSTONE : TEXT_MIN_WORDS;
  const params = { count, min };
  if (count >= min)
    return result('textLength', 'good', cornerstone ? 'goodCornerstone' : 'good', params);
  if (cornerstone ? count >= TEXT_MIN_WORDS : count >= 250) {
    return result('textLength', 'improvable', cornerstone ? 'shortCornerstone' : 'short', params);
  }
  return result('textLength', 'problem', cornerstone ? 'tooShortCornerstone' : 'tooShort', params);
};

// 13 --------------------------------------------------------------------------------------------------------------
const singleH1: Check = ({ paper }) => {
  const count = paper.headings.filter((heading) => heading.level === 1).length;
  if (count === 1) return result('singleH1', 'good', 'good');
  if (count === 0) return result('singleH1', 'problem', 'none');
  return result('singleH1', 'problem', 'many', { count });
};

// 14 --------------------------------------------------------------------------------------------------------------
const imagesPresent: Check = ({ paper }) => {
  const count = paper.doc.images.length;
  return count > 0
    ? result('imagesPresent', 'good', 'good', { count })
    : result('imagesPresent', 'problem', 'none');
};

// 15 --------------------------------------------------------------------------------------------------------------
const FILE_NAME =
  /^(?:img|dsc|dscn|image|photo|foto|pxl|screenshot|captura)[\s_-]*\d+\b|\.(?:jpe?g|png|webp|avif|gif|heic)$|^[\w-]*_\d{3,}[\w-]*$/i;
const GENERIC_ALT =
  /^(?:imagen|foto|fotografia|image|photo|picture|pic)(?:\s+(?:de|of|del|a|an|the))?\b/i;

const imageAltAttributes: Check = ({ paper }) => {
  const images = paper.doc.images;
  if (images.length === 0) return null;
  const alts = images.map((image) => image.alt.trim());
  const missing = alts.filter((alt) => alt === '').length;
  const fileNames = alts.filter((alt) => alt !== '' && FILE_NAME.test(alt)).length;
  if (fileNames > 0)
    return result('imageAltAttributes', 'problem', 'fileName', { count: fileNames });
  if (missing > 0) {
    return result('imageAltAttributes', 'improvable', 'missing', {
      count: missing,
      total: images.length,
    });
  }
  const generic = alts.filter(
    (alt) => GENERIC_ALT.test(alt.normalize('NFD').replace(/\p{M}/gu, '')) || alt.length < 5,
  ).length;
  if (generic > 0) return result('imageAltAttributes', 'improvable', 'generic', { count: generic });
  const tooLong = alts.filter((alt) => alt.length > 200).length;
  if (tooLong > 0) return result('imageAltAttributes', 'improvable', 'tooLong', { count: tooLong });
  return result('imageAltAttributes', 'good', 'good', { total: images.length });
};

// 16 --------------------------------------------------------------------------------------------------------------
const internalLinks: Check = ({ paper }) => {
  const internal = paper.doc.links.filter((link) => link.internal);
  const followed = internal.filter((link) => !link.nofollow).length;
  const cornerstone = paper.doc.cornerstone;
  if (internal.length === 0) return result('internalLinks', 'problem', 'none');
  if (followed === 0) return result('internalLinks', 'improvable', 'nofollow');
  if (cornerstone && followed < 3) {
    return result('internalLinks', 'improvable', 'fewCornerstone', { count: followed, min: 3 });
  }
  return result('internalLinks', 'good', 'good', { count: followed });
};

// 17 --------------------------------------------------------------------------------------------------------------
const outboundLinks: Check = ({ paper }) => {
  const outbound = paper.doc.links.filter((link) => !link.internal);
  const followed = outbound.filter((link) => !link.nofollow).length;
  if (outbound.length === 0) return result('outboundLinks', 'improvable', 'none');
  if (followed === 0) return result('outboundLinks', 'improvable', 'nofollow');
  return result('outboundLinks', 'good', 'good', { count: followed });
};

// 18 --------------------------------------------------------------------------------------------------------------
const titleWidth: Check = ({ paper }) => {
  const title = paper.doc.seoTitle.trim();
  if (!title) return result('titleWidth', 'problem', 'empty');
  const width = Math.round(textWidth(title));
  const params = { width, max: TITLE_MAX_WIDTH_PX };
  if (width > TITLE_MAX_WIDTH_PX) return result('titleWidth', 'problem', 'tooWide', params);
  if (width < TITLE_MIN_WIDTH_PX) return result('titleWidth', 'improvable', 'short', params);
  return result('titleWidth', 'good', 'good', params);
};

// 19 --------------------------------------------------------------------------------------------------------------
const metaDescriptionLength: Check = ({ paper }) => {
  const length = [...paper.doc.metaDescription.trim()].length;
  const params = { length, min: META_DESCRIPTION_MIN, max: META_DESCRIPTION_MAX };
  if (length === 0) return result('metaDescriptionLength', 'problem', 'empty');
  if (length < META_DESCRIPTION_MIN)
    return result('metaDescriptionLength', 'improvable', 'short', params);
  if (length > META_DESCRIPTION_MAX)
    return result('metaDescriptionLength', 'improvable', 'long', params);
  return result('metaDescriptionLength', 'good', 'good', params);
};

// 20 --------------------------------------------------------------------------------------------------------------
const slugQuality: Check = ({ paper, locale }) => {
  if (paper.slugPath === '/') return null;
  const lastSegment = paper.slugPath.split('/').pop() ?? '';
  const segmentWords = foldedWords(lastSegment.replace(/[-_]+/g, ' '));
  // Solo palabras función cortas (artículos, preposiciones, conjunciones: «de», «la», «para», «the»…) y solo si la ruta
  // tiene más de una palabra: «/nosotros» o «/about» son rutas legítimas aunque sean palabras vacías.
  const stopwords =
    segmentWords.length > 1
      ? [...new Set(segmentWords.filter((word) => word.length <= 4 && isStopword(word, locale)))]
      : [];
  const length = paper.slugPath.length;
  if (length > SLUG_MAX_LENGTH) {
    return result('slugQuality', 'improvable', 'tooLong', { length, max: SLUG_MAX_LENGTH });
  }
  if (segmentWords.length > SLUG_MAX_WORDS) {
    return result('slugQuality', 'improvable', 'tooManyWords', {
      count: segmentWords.length,
      max: SLUG_MAX_WORDS,
    });
  }
  if (stopwords.length > 0) {
    return result('slugQuality', 'improvable', 'stopwords', { words: stopwords.join(', ') });
  }
  return result('slugQuality', 'good', 'good');
};

// 21 --------------------------------------------------------------------------------------------------------------
const titleUnique: Check = ({ paper, context }) => {
  const duplicates = context.duplicateTitleCount;
  if (duplicates === null || duplicates === undefined || !paper.doc.seoTitle.trim()) return null;
  return duplicates === 0
    ? result('titleUnique', 'good', 'good')
    : result('titleUnique', 'problem', 'duplicate', { count: duplicates });
};

// 22 --------------------------------------------------------------------------------------------------------------
const indexability: Check = ({ context }) => {
  if (context.robotsIndex === undefined) return null;
  if (!context.robotsIndex) return result('indexability', 'problem', 'noindex');
  const canonical = context.canonicalUrl?.trim();
  const self = context.selfUrl?.trim();
  if (canonical && self && stripTrailing(canonical) !== stripTrailing(self)) {
    return result('indexability', 'improvable', 'canonicalElsewhere', { url: canonical });
  }
  return result('indexability', 'good', 'good');
};

const stripTrailing = (url: string): string => url.replace(/\/+$/, '').toLowerCase();

/** Las 22 comprobaciones, en orden. */
export const SEO_CHECKS: readonly Check[] = [
  keyphraseLength,
  keyphraseInTitle,
  keyphraseInMetaDescription,
  keyphraseInSlug,
  keyphraseInIntroduction,
  keyphraseInH1,
  keyphraseInSubheadings,
  keyphraseDensity,
  keyphraseInImageAlt,
  keyphraseUsedBefore,
  relatedKeyphrases,
  textLength,
  singleH1,
  imagesPresent,
  imageAltAttributes,
  internalLinks,
  outboundLinks,
  titleWidth,
  metaDescriptionLength,
  slugQuality,
  titleUnique,
  indexability,
];

/**
 * Las que solo miran los metadatos (título, descripción, ruta, robots): son las del SEO de entidades del catálogo,
 * cuyo contenido está en código y no se analiza aquí.
 */
export const METADATA_CHECKS: readonly Check[] = [
  keyphraseLength,
  keyphraseInTitle,
  keyphraseInMetaDescription,
  keyphraseInSlug,
  keyphraseUsedBefore,
  titleWidth,
  metaDescriptionLength,
  titleUnique,
  indexability,
];
