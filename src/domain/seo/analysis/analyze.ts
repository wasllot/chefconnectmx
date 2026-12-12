import type { SeoDocument } from '../document';
import { buildPaper } from './paper';
import { READABILITY_CHECKS } from './readability-checks';
import { group } from './result';
import { METADATA_CHECKS, SEO_CHECKS, type SeoCheckInput } from './seo-checks';
import { parseKeyphrase } from './text';
import type { AnalysisContext, AnalysisGroup, AnalysisReport, Rating } from './types';

/**
 * Análisis completo de una página del builder: 22 comprobaciones SEO y 8 de legibilidad, con su puntaje global
 * (0–100) cada grupo. Es puro y síncrono: el panel lo corre en el navegador con un retardo tras cada cambio.
 */
export function analyzeDocument(doc: SeoDocument, context: AnalysisContext = {}): AnalysisReport {
  const paper = buildPaper(doc);
  const input: SeoCheckInput = {
    paper,
    locale: doc.locale,
    keyphrase: parseKeyphrase(doc.focusKeyphrase, doc.locale),
    context,
  };
  return {
    seo: group(SEO_CHECKS.map((check) => check(input))),
    readability: group(READABILITY_CHECKS.map((check) => check(paper, doc.locale))),
  };
}

/**
 * Análisis solo de metadatos (título, descripción, ruta, frase clave, robots) para aliados, zonas, ocasiones y el
 * listado: su contenido vive en código, así que no hay legibilidad ni comprobaciones de texto.
 */
export function analyzeMetadata(doc: SeoDocument, context: AnalysisContext = {}): AnalysisGroup {
  const input: SeoCheckInput = {
    paper: buildPaper({ ...doc, blocks: [], images: [], links: [] }),
    locale: doc.locale,
    keyphrase: parseKeyphrase(doc.focusKeyphrase, doc.locale),
    context,
  };
  return group(METADATA_CHECKS.map((check) => check(input)));
}

/** Versión de la forma de la instantánea que se guarda en `seo_meta.analysis_snapshot`. */
export const SNAPSHOT_VERSION = 1;

export interface AnalysisSnapshot {
  readonly version: number;
  readonly analyzedAt: string;
  readonly seo: SnapshotGroup;
  readonly readability: SnapshotGroup | null;
}

interface SnapshotGroup {
  readonly score: number;
  readonly rating: Rating;
  readonly results: ReadonlyArray<{
    readonly id: string;
    readonly rating: Rating;
    readonly variant: string;
    readonly params: Readonly<Record<string, string | number>>;
  }>;
}

const compact = (analysis: AnalysisGroup): SnapshotGroup => ({
  score: analysis.score,
  rating: analysis.rating,
  results: analysis.results.map(({ id, rating, variant, params }) => ({
    id,
    rating,
    variant,
    params,
  })),
});

/** Instantánea compacta del análisis para guardarla con los metadatos (tableros y auditoría). */
export function toSnapshot(
  seo: AnalysisGroup,
  readability: AnalysisGroup | null,
  now: Date,
): AnalysisSnapshot {
  return {
    version: SNAPSHOT_VERSION,
    analyzedAt: now.toISOString(),
    seo: compact(seo),
    readability: readability ? compact(readability) : null,
  };
}
