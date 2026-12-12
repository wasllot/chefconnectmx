'use client';

import { ChevronDown } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { cn } from '@/components/ui/cn';
import type { AnalysisGroup, CheckResult, Rating } from '@/domain/seo/analysis/types';
import { RATING_COLOR, RATING_TEXT } from './length-meter';

const ORDER: readonly Rating[] = ['problem', 'improvable', 'good'];

/** Semáforo de un puntaje (punto de color + número + calificación). */
export function ScoreBadge({
  label,
  group,
  pending = false,
}: {
  label: string;
  group: AnalysisGroup | null;
  pending?: boolean;
}) {
  const t = useTranslations('seo.analysis');
  const rating = group?.rating ?? null;
  return (
    <div className="flex min-w-0 items-center gap-3 rounded-xl border border-line bg-white px-3.5 py-3">
      <span
        aria-hidden="true"
        className={cn(
          'relative flex size-9 shrink-0 items-center justify-center rounded-full text-[0.8125rem] font-semibold text-white tabular-nums',
          rating ? RATING_COLOR[rating] : 'bg-stone/30',
          pending && 'animate-pulse',
        )}
      >
        {group ? group.score : '–'}
      </span>
      <div className="min-w-0">
        <p className="truncate text-sm font-semibold text-ink">{label}</p>
        <p className={cn('text-xs', rating ? RATING_TEXT[rating] : 'text-stone')}>
          {rating ? t(`ratings.${rating}`) : t('notAvailable')}
          <span className="sr-only">
            {group ? ` · ${t('scoreOf', { score: group.score })}` : ''}
          </span>
        </p>
      </div>
    </div>
  );
}

/** Texto de una comprobación a partir de su código y parámetros (nunca viene texto del motor). */
export function useCheckMessage() {
  const t = useTranslations('seo.analysis');
  return (result: CheckResult): { readonly title: string; readonly text: string } => {
    const params: Record<string, string | number> = { ...result.params };
    if (typeof params['level'] === 'string') {
      params['level'] = t(`levels.${params['level']}` as Parameters<typeof t>[0]);
    }
    if (typeof params['formula'] === 'string') {
      params['formula'] = t(`formulas.${params['formula']}` as Parameters<typeof t>[0]);
    }
    return {
      title: t(`titles.${result.id}` as Parameters<typeof t>[0]),
      text: t(`checks.${result.id}.${result.variant}` as Parameters<typeof t>[0], params as never),
    };
  };
}

/** Lista de resultados agrupada: problemas, mejorables y buenos (estos plegados). */
export function AnalysisResults({ group }: { group: AnalysisGroup }) {
  const t = useTranslations('seo.analysis');
  const message = useCheckMessage();
  return (
    <div className="space-y-4">
      {ORDER.map((rating) => {
        const results = group.results.filter((result) => result.rating === rating);
        if (results.length === 0) return null;
        const list = (
          <ul className="space-y-2.5">
            {results.map((result) => {
              const { title, text } = message(result);
              return (
                <li key={result.id} className="flex gap-2.5 text-[0.8125rem] leading-relaxed">
                  <span
                    aria-hidden="true"
                    className={cn('mt-1.5 size-2.5 shrink-0 rounded-full', RATING_COLOR[rating])}
                  />
                  <p className="text-ink">
                    <span className="font-semibold">{title}:</span>{' '}
                    <span className="text-stone">{text}</span>
                  </p>
                </li>
              );
            })}
          </ul>
        );
        const heading = (
          <span className="flex items-center gap-2 text-xs font-semibold tracking-[0.08em] uppercase">
            <span className={RATING_TEXT[rating]}>{t(`groups.${rating}`)}</span>
            <span className="rounded-full bg-bone px-1.5 py-px text-[0.6875rem] text-stone">
              {results.length}
            </span>
          </span>
        );
        return rating === 'good' ? (
          <details key={rating} className="group/good">
            <summary className="flex cursor-pointer list-none items-center justify-between gap-2 rounded-md py-1 focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none [&::-webkit-details-marker]:hidden">
              {heading}
              <ChevronDown
                aria-hidden="true"
                className="size-4 text-stone transition-transform group-open/good:rotate-180"
              />
            </summary>
            <div className="pt-2.5">{list}</div>
          </details>
        ) : (
          <section key={rating} className="space-y-2.5">
            <h4>{heading}</h4>
            {list}
          </section>
        );
      })}
    </div>
  );
}
