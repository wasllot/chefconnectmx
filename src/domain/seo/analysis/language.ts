import { eng } from 'stopword/src/stopwords_eng.js';
import { spa } from 'stopword/src/stopwords_spa.js';
import type { Locale } from '@/domain/shared/types';
import { fold } from './normalize';

/**
 * Listas de palabras del análisis, redactadas para este proyecto (no se copian listas de otros analizadores: ver
 * docs/research/03 §3.3). Todas van **plegadas**: minúsculas y sin tildes (la ñ se conserva), igual que `fold()`.
 */

/**
 * Palabras vacías del español: la lista de `stopword` (59) es corta, así que se amplía con artículos, preposiciones,
 * conjunciones, pronombres, auxiliares y cuantificadores frecuentes.
 */
// prettier-ignore
const EXTRA_STOPWORDS_ES = [
  // Artículos y contracciones
  'el', 'la', 'los', 'las', 'lo', 'un', 'una', 'unos', 'unas', 'al', 'del',
  // Preposiciones
  'a', 'ante', 'bajo', 'con', 'contra', 'de', 'desde', 'durante', 'en', 'entre', 'hacia', 'hasta', 'mediante',
  'para', 'por', 'segun', 'sin', 'sobre', 'tras', 'via',
  // Conjunciones y nexos
  'y', 'e', 'ni', 'o', 'u', 'pero', 'sino', 'aunque', 'que', 'si', 'pues', 'como', 'cuando', 'donde', 'mientras',
  // Pronombres y posesivos
  'yo', 'tu', 'el', 'ella', 'ello', 'nosotros', 'nosotras', 'vosotros', 'vosotras', 'ellos', 'ellas', 'usted',
  'ustedes', 'me', 'te', 'se', 'nos', 'os', 'le', 'les', 'mi', 'mis', 'tus', 'su', 'sus', 'nuestro', 'nuestra',
  'nuestros', 'nuestras', 'vuestro', 'vuestra', 'este', 'esta', 'estos', 'estas', 'ese', 'esa', 'esos', 'esas',
  'aquel', 'aquella', 'aquellos', 'aquellas', 'esto', 'eso', 'aquello', 'quien', 'quienes', 'cual', 'cuales',
  'cuyo', 'cuya',
  // Verbos auxiliares muy frecuentes
  'es', 'son', 'ser', 'fue', 'era', 'estar', 'esta', 'estan', 'hay', 'ha', 'han', 'haber', 'sea',
  // Adverbios y cuantificadores
  'muy', 'mas', 'menos', 'ya', 'no', 'tan', 'tanto', 'asi', 'aqui', 'alli', 'ahi', 'todo', 'toda', 'todos', 'todas',
  'cada', 'otro', 'otra', 'otros', 'otras', 'mucho', 'mucha', 'muchos', 'muchas', 'poco', 'poca', 'pocos', 'pocas',
  'algun', 'alguna', 'algunos', 'algunas', 'ningun', 'ninguna',
];

// prettier-ignore
const EXTRA_STOPWORDS_EN = ['a', 'an', 'the', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'with', 'by', 'at', 'from'];

const STOPWORDS: Readonly<Record<Locale, ReadonlySet<string>>> = {
  es: new Set([...spa, ...EXTRA_STOPWORDS_ES].map(fold)),
  en: new Set([...eng, ...EXTRA_STOPWORDS_EN].map(fold)),
};

/** ¿Es una palabra vacía (función) en ese idioma? Recibe la palabra ya plegada. */
export const isStopword = (word: string, locale: Locale): boolean => STOPWORDS[locale].has(word);

/**
 * Palabras y expresiones de transición (conectores). Una oración «tiene transición» si contiene alguna. Las de varias
 * palabras se buscan como secuencia.
 */
// prettier-ignore
export const TRANSITION_WORDS: Readonly<Record<Locale, readonly string[]>> = {
  es: [
    'ademas', 'tambien', 'asimismo', 'igualmente', 'incluso', 'encima', 'sin embargo', 'no obstante', 'en cambio',
    'aun asi', 'con todo', 'a pesar de', 'pese a', 'aunque', 'por lo tanto', 'por tanto', 'por eso', 'por ello',
    'asi que', 'de modo que', 'de manera que', 'en consecuencia', 'por consiguiente', 'por ende', 'porque',
    'ya que', 'puesto que', 'dado que', 'debido a', 'gracias a', 'pues', 'primero', 'en primer lugar',
    'en segundo lugar', 'para empezar', 'para comenzar', 'luego', 'despues', 'a continuacion', 'enseguida',
    'mientras', 'mientras tanto', 'al mismo tiempo', 'antes', 'antes de', 'finalmente', 'por ultimo', 'al final',
    'para terminar', 'en resumen', 'en sintesis', 'en conclusion', 'en definitiva', 'en suma', 'por ejemplo',
    'es decir', 'o sea', 'en otras palabras', 'dicho de otro modo', 'de hecho', 'en efecto', 'en realidad',
    'sobre todo', 'en particular', 'especialmente', 'concretamente', 'por un lado', 'por otro lado',
    'por una parte', 'por otra parte', 'del mismo modo', 'de igual forma', 'de igual manera', 'a diferencia de',
    'al contrario', 'por el contrario', 'para que', 'con el fin de', 'a fin de', 'cuando', 'tan pronto como',
    'hasta que', 'desde que', 'entonces', 'claro esta', 'por supuesto', 'en general', 'en cuanto a',
    'respecto a', 'en lugar de', 'en vez de', 'sin duda', 'ahora bien',
  ],
  en: [
    'also', 'besides', 'furthermore', 'moreover', 'in addition', 'additionally', 'as well as', 'however',
    'nevertheless', 'nonetheless', 'still', 'yet', 'although', 'though', 'even though', 'instead', 'otherwise',
    'on the other hand', 'in contrast', 'by contrast', 'whereas', 'while', 'therefore', 'thus', 'hence',
    'consequently', 'as a result', 'so that', 'because', 'since', 'due to', 'thanks to', 'first', 'firstly',
    'second', 'secondly', 'third', 'next', 'then', 'after', 'afterwards', 'later', 'meanwhile', 'before',
    'finally', 'lastly', 'eventually', 'in the end', 'in short', 'in summary', 'to sum up', 'in conclusion',
    'overall', 'for example', 'for instance', 'such as', 'namely', 'that is', 'in other words', 'in fact',
    'indeed', 'of course', 'above all', 'especially', 'in particular', 'particularly', 'similarly', 'likewise',
    'in the same way', 'in order to', 'until', 'once', 'as soon as', 'unless', 'when', 'whenever',
    'at the same time', 'to begin with', 'to start with', 'as long as', 'rather', 'instead of',
  ],
};

/**
 * Voz pasiva en español: formas de «ser» que, seguidas de un participio, forman la pasiva perifrástica («fue
 * preparado», «serán servidas»). «Estar + participio» es un estado, no una pasiva: no se cuenta.
 */
// prettier-ignore
export const SER_FORMS_ES: ReadonlySet<string> = new Set([
  'ser', 'siendo', 'sido', 'soy', 'eres', 'es', 'somos', 'sois', 'son', 'era', 'eras', 'eramos', 'erais', 'eran',
  'fui', 'fuiste', 'fue', 'fuimos', 'fuisteis', 'fueron', 'sere', 'seras', 'sera', 'seremos', 'sereis', 'seran',
  'seria', 'serias', 'seriamos', 'seriais', 'serian', 'sea', 'seas', 'seamos', 'seais', 'sean', 'fuera', 'fueras',
  'fueramos', 'fuerais', 'fueran', 'fuese', 'fueses', 'fuesemos', 'fueseis', 'fuesen',
]);

/** Participios irregulares frecuentes del español (con sus flexiones de género y número se generan abajo). */
// prettier-ignore
const IRREGULAR_PARTICIPLES_ES = [
  'hecho', 'dicho', 'escrito', 'visto', 'puesto', 'abierto', 'cubierto', 'vuelto', 'roto', 'muerto', 'resuelto',
  'impreso', 'frito', 'provisto', 'satisfecho', 'devuelto', 'descubierto', 'compuesto', 'propuesto', 'dispuesto',
  'expuesto', 'supuesto', 'repuesto', 'deshecho', 'envuelto', 'revuelto', 'absuelto', 'disuelto', 'inscrito',
  'descrito', 'prescrito', 'suscrito', 'previsto', 'revisto', 'rehecho', 'contradicho', 'predicho',
];

export const IRREGULAR_PARTICIPLE_FORMS_ES: ReadonlySet<string> = new Set(
  IRREGULAR_PARTICIPLES_ES.flatMap((word) => {
    const stem = word.slice(0, -1);
    return [word, `${stem}a`, `${stem}os`, `${stem}as`];
  }),
);

/** Formas de «to be» que forman la pasiva en inglés. */
// prettier-ignore
export const BE_FORMS_EN: ReadonlySet<string> = new Set([
  'be', 'been', 'being', 'am', 'is', 'are', 'was', 'were', "isn't", "aren't", "wasn't", "weren't",
]);

/** Participios irregulares frecuentes del inglés. */
// prettier-ignore
export const IRREGULAR_PARTICIPLES_EN: ReadonlySet<string> = new Set([
  'made', 'done', 'seen', 'given', 'taken', 'written', 'known', 'shown', 'built', 'brought', 'bought', 'caught',
  'taught', 'thought', 'found', 'held', 'kept', 'left', 'lost', 'meant', 'met', 'paid', 'said', 'sent', 'sold',
  'told', 'understood', 'won', 'chosen', 'driven', 'eaten', 'fallen', 'forgotten', 'gotten', 'hidden', 'ridden',
  'risen', 'spoken', 'stolen', 'thrown', 'worn', 'begun', 'drunk', 'sung', 'cut', 'put', 'set', 'shut', 'hit',
  'hurt', 'read', 'led', 'fed', 'grown', 'drawn', 'broken', 'frozen', 'woven', 'forbidden', 'beaten', 'bitten',
  'blown', 'flown', 'sworn', 'torn', 'served', 'cooked', 'baked',
]);

/** Adjetivos terminados en -ed que casi nunca forman pasiva tras «be» («I am tired»). */
// prettier-ignore
export const NON_PASSIVE_ED_EN: ReadonlySet<string> = new Set([
  'tired', 'interested', 'excited', 'worried', 'bored', 'pleased', 'surprised', 'amazed', 'scared', 'annoyed',
  'confused', 'delighted', 'disappointed', 'embarrassed', 'frightened', 'relaxed', 'satisfied', 'shocked',
  'talented', 'based', 'located', 'needed', 'red', 'bed', 'shed', 'speed', 'seed', 'feed', 'weed', 'indeed',
]);

/** Abreviaturas comunes: un punto después de ellas no cierra la oración. */
// prettier-ignore
export const ABBREVIATIONS: ReadonlySet<string> = new Set([
  'sr', 'sra', 'srta', 'dr', 'dra', 'lic', 'ing', 'arq', 'prof', 'etc', 'aprox', 'ej', 'pag', 'num', 'no', 'av',
  'col', 'tel', 'mr', 'mrs', 'ms', 'st', 'vs', 'approx', 'eg', 'ie', 'inc', 'ltd', 'jr',
]);
