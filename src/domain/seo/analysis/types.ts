/**
 * Tipos del motor de análisis SEO y de legibilidad (al estilo de los semáforos de los plugins de WordPress, con
 * implementación, umbrales documentados y listas de palabras propias: docs/research/03 §3.3 y §3.5.3).
 *
 * Cada comprobación devuelve un **código** y sus **parámetros**, nunca texto: la interfaz busca el mensaje en
 * `messages/{es,en}/seo.json` → `seo.analysis.checks.<id>.<variante>`.
 */

/** Calificación de una comprobación o de un puntaje global (semáforo). */
export type Rating = 'good' | 'improvable' | 'problem';

/** Las 22 comprobaciones SEO, en el orden en que se documentan (docs/SEO-ANALISIS.md). */
export const SEO_CHECK_IDS = [
  'keyphraseLength',
  'keyphraseInTitle',
  'keyphraseInMetaDescription',
  'keyphraseInSlug',
  'keyphraseInIntroduction',
  'keyphraseInH1',
  'keyphraseInSubheadings',
  'keyphraseDensity',
  'keyphraseInImageAlt',
  'keyphraseUsedBefore',
  'relatedKeyphrases',
  'textLength',
  'singleH1',
  'imagesPresent',
  'imageAltAttributes',
  'internalLinks',
  'outboundLinks',
  'titleWidth',
  'metaDescriptionLength',
  'slugQuality',
  'titleUnique',
  'indexability',
] as const;
export type SeoCheckId = (typeof SEO_CHECK_IDS)[number];

/** Las 8 comprobaciones de legibilidad. */
export const READABILITY_CHECK_IDS = [
  'readingEase',
  'sentenceLength',
  'paragraphLength',
  'subheadingDistribution',
  'transitionWords',
  'passiveVoice',
  'consecutiveSentences',
  'sentenceVariety',
] as const;
export type ReadabilityCheckId = (typeof READABILITY_CHECK_IDS)[number];

export type CheckId = SeoCheckId | ReadabilityCheckId;

export type CheckParams = Readonly<Record<string, string | number>>;

/** Resultado de una comprobación. */
export interface CheckResult {
  readonly id: CheckId;
  readonly rating: Rating;
  /** Puntaje 0–9 (convención documentada: problema ≤ 4, mejorable 5–7, bueno 8–9). */
  readonly score: number;
  /** Variante del mensaje: la clave es `seo.analysis.checks.<id>.<variant>`. */
  readonly variant: string;
  readonly params: CheckParams;
}

/** Resultado de un grupo (SEO o legibilidad): comprobaciones aplicables y puntaje global 0–100. */
export interface AnalysisGroup {
  readonly score: number;
  readonly rating: Rating;
  readonly results: readonly CheckResult[];
}

export interface AnalysisReport {
  readonly seo: AnalysisGroup;
  readonly readability: AnalysisGroup;
}

/**
 * Lo que el análisis no puede saber por el documento y le dan desde fuera (la API o el formulario). Todo es
 * opcional: sin el dato, la comprobación correspondiente no se evalúa.
 */
export interface AnalysisContext {
  /**
   * Cuántas otras páginas o entidades usan ya la frase clave (`GET /admin/seo/keyphrase/check`). `null` = aún no se
   * sabe (la comprobación no aparece).
   */
  readonly keyphraseUsedBy?: number | null;
  /** Cuántas otras páginas o entidades tienen el mismo título SEO (auditoría de la API). `null` = no se sabe. */
  readonly duplicateTitleCount?: number | null;
  readonly robotsIndex?: boolean;
  /** Canonical propio (absoluto); vacío o `null` = la propia URL. */
  readonly canonicalUrl?: string | null;
  /** URL pública de la página (absoluta): para saber si el canonical apunta a otra. */
  readonly selfUrl?: string | null;
}
