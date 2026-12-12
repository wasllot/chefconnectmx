import type { AnalysisGroup, CheckId, CheckParams, CheckResult, Rating } from './types';

/** Puntaje 0–9 de cada calificación (convención documentada: problema ≤ 4, mejorable 5–7, bueno 8–9). */
const SCORE: Readonly<Record<Rating, number>> = { good: 9, improvable: 6, problem: 3 };

export const result = (
  id: CheckId,
  rating: Rating,
  variant: string,
  params: CheckParams = {},
): CheckResult => ({ id, rating, score: SCORE[rating], variant, params });

/** Umbrales del puntaje global (0–100): verde desde 70, naranja desde 45. */
export const GOOD_FROM = 70;
export const IMPROVABLE_FROM = 45;

export const ratingFor = (score: number): Rating =>
  score >= GOOD_FROM ? 'good' : score >= IMPROVABLE_FROM ? 'improvable' : 'problem';

/**
 * Agrupa resultados y calcula el puntaje global: suma de puntajes ÷ (comprobaciones aplicables × 9) × 100. Las
 * comprobaciones que no aplican (`null`) no cuentan. Sin ninguna aplicable el puntaje es 0.
 */
export function group(results: ReadonlyArray<CheckResult | null>): AnalysisGroup {
  const applicable = results.filter((r): r is CheckResult => r !== null);
  const score =
    applicable.length === 0
      ? 0
      : Math.round(
          (applicable.reduce((sum, r) => sum + r.score, 0) / (applicable.length * 9)) * 100,
        );
  return { score, rating: ratingFor(score), results: applicable };
}

/** Porcentaje redondeado a un decimal. */
export const percent = (part: number, total: number): number =>
  total === 0 ? 0 : Math.round((part / total) * 1000) / 10;
