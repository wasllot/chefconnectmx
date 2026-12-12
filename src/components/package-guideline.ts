import { getTranslations } from 'next-intl/server';
import type { PriceGuideline } from '@/domain/pricing/price-guideline';
import type { Locale } from '@/domain/shared/types';

/**
 * Texto de referencia con el rango de precios sugerido por ChefConnectMX para este tipo de aliado.
 * Es solo orientativo: nunca impide publicar otro precio. `null` si el equipo aún no define rangos.
 */
export async function guidelineHint(
  guidelines: readonly PriceGuideline[],
  locale: Locale,
): Promise<string | null> {
  if (guidelines.length === 0) return null;
  const t = await getTranslations('studio.packages');
  const min = guidelines.map((g) => g.suggestedMin).reduce((a, b) => a.min(b));
  const max = guidelines.map((g) => g.suggestedMax).reduce((a, b) => a.max(b));
  return t('suggested', { min: min.format(locale), max: max.format(locale) });
}
