'use client';

import { useTranslations } from 'next-intl';
import { parseAsStringLiteral, useQueryStates } from 'nuqs';
import { useTransition } from 'react';
import { GRANULARITIES, TIMESERIES_METRICS } from '@/application/read-models/panels';
import { cn } from '@/components/ui/cn';
import { NativeSelect } from '@/components/ui/field';

const parsers = {
  metric: parseAsStringLiteral(TIMESERIES_METRICS)
    .withDefault('requests')
    .withOptions({ shallow: false, history: 'replace' }),
  granularity: parseAsStringLiteral(GRANULARITIES)
    .withDefault('day')
    .withOptions({ shallow: false, history: 'replace' }),
};

/** Selector de la medida y la agrupación de la gráfica de tendencia (en la URL). */
export function MetricSwitcher() {
  const t = useTranslations('panel.overview');
  const [pending, startTransition] = useTransition();
  const [{ metric, granularity }, setState] = useQueryStates(parsers, { startTransition });
  return (
    <div
      className={cn(
        'flex flex-wrap items-center gap-2 transition-opacity',
        pending && 'opacity-60',
      )}
    >
      <label>
        <span className="sr-only">{t('metricLabel')}</span>
        <NativeSelect
          value={metric}
          onChange={(event) =>
            void setState({ metric: event.target.value as (typeof TIMESERIES_METRICS)[number] })
          }
          className="h-9 w-auto py-1.5 text-[0.8125rem]"
        >
          {TIMESERIES_METRICS.map((m) => (
            <option key={m} value={m}>
              {t(`metrics.${m}`)}
            </option>
          ))}
        </NativeSelect>
      </label>
      <div
        role="group"
        aria-label={t('granularityLabel')}
        className="flex rounded-lg border border-line bg-white p-0.5"
      >
        {GRANULARITIES.map((g) => (
          <button
            key={g}
            type="button"
            aria-pressed={granularity === g}
            onClick={() => void setState({ granularity: g })}
            className={cn(
              'min-h-8 rounded-md px-2.5 text-xs font-semibold transition-colors',
              granularity === g ? 'bg-night text-cream' : 'text-stone hover:text-ink',
            )}
          >
            {t(`granularity.${g}`)}
          </button>
        ))}
      </div>
    </div>
  );
}
