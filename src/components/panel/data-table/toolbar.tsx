'use client';

import { Download, RotateCcw, Search, X } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useSearchParams } from 'next/navigation';
import { useQueryStates } from 'nuqs';
import { useMemo, useTransition } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { Input, NativeSelect } from '@/components/ui/field';
import { filterParser, tableParsers } from './url-state';

export interface TableFilter {
  readonly key: string;
  readonly label: string;
  readonly options: ReadonlyArray<{ readonly value: string; readonly label: string }>;
}

/**
 * Barra de herramientas de una tabla: búsqueda (con espera de 350 ms), filtros de lista, periodo (`from`/`to`),
 * limpiar y exportar CSV con los mismos filtros. Todo vive en la URL: se puede compartir y volver atrás.
 */
export function TableToolbar({
  searchLabel,
  filters = [],
  dateRange = false,
  exportHref,
}: {
  /** Texto de ayuda del buscador; sin él no hay buscador. */
  searchLabel?: string;
  filters?: readonly TableFilter[];
  dateRange?: boolean;
  /** Ruta de la descarga CSV (p. ej. `/api/panel/export/bookings`); se le añaden los filtros actuales. */
  exportHref?: string;
}) {
  const t = useTranslations('panel.table');
  const [, startTransition] = useTransition();
  const filterParsers = useMemo(
    () => Object.fromEntries(filters.map((filter) => [filter.key, filterParser])),
    [filters],
  );
  const [state, setState] = useQueryStates(
    { q: tableParsers.q, page: tableParsers.page, from: tableParsers.from, to: tableParsers.to },
    { startTransition },
  );
  const [filterState, setFilters] = useQueryStates(filterParsers, { startTransition });
  const params = useSearchParams();

  const active =
    state.q !== '' ||
    state.from !== null ||
    state.to !== null ||
    filters.some((filter) => filterState[filter.key]);

  const reset = () => {
    void setState({ q: null, from: null, to: null, page: null });
    void setFilters(Object.fromEntries(filters.map((filter) => [filter.key, null])));
  };

  const exportUrl = useMemo(() => {
    if (!exportHref) return null;
    const query = new URLSearchParams(params);
    for (const key of ['page', 'perPage', 'hide', 'ok', 'error']) query.delete(key);
    const qs = query.toString();
    return qs ? `${exportHref}?${qs}` : exportHref;
  }, [exportHref, params]);

  return (
    <>
      {searchLabel && (
        <div className="relative w-full sm:w-72">
          <Search
            className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-stone"
            aria-hidden="true"
          />
          <Input
            type="search"
            value={state.q}
            onChange={(event) => void setState({ q: event.target.value || null, page: null })}
            placeholder={searchLabel}
            aria-label={searchLabel}
            className="h-9 pr-8 pl-9"
          />
          {state.q && (
            <button
              type="button"
              onClick={() => void setState({ q: null, page: null })}
              className="absolute top-1/2 right-2 flex size-6 -translate-y-1/2 items-center justify-center rounded-md text-stone hover:bg-night/5 hover:text-ink"
              aria-label={t('clearSearch')}
            >
              <X className="size-3.5" aria-hidden="true" />
            </button>
          )}
        </div>
      )}

      {filters.map((filter) => (
        <label key={filter.key} className="flex items-center">
          <span className="sr-only">{filter.label}</span>
          <NativeSelect
            value={filterState[filter.key] ?? ''}
            onChange={(event) => {
              void setFilters({ [filter.key]: event.target.value || null });
              void setState({ page: null });
            }}
            className={cn(
              'h-9 w-auto min-w-36 py-1.5 text-[0.8125rem]',
              filterState[filter.key] && 'border-brand-700/50 bg-brand-50/60',
            )}
          >
            <option value="">{t('filterAll', { filter: filter.label })}</option>
            {filter.options.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </NativeSelect>
        </label>
      ))}

      {dateRange && (
        <div className="flex items-center gap-1.5">
          <label>
            <span className="sr-only">{t('from')}</span>
            <Input
              type="date"
              value={state.from ?? ''}
              max={state.to ?? undefined}
              onChange={(event) => void setState({ from: event.target.value || null, page: null })}
              className="h-9 w-[9.5rem] py-1.5 text-[0.8125rem]"
            />
          </label>
          <span aria-hidden="true" className="text-stone">
            –
          </span>
          <label>
            <span className="sr-only">{t('to')}</span>
            <Input
              type="date"
              value={state.to ?? ''}
              min={state.from ?? undefined}
              onChange={(event) => void setState({ to: event.target.value || null, page: null })}
              className="h-9 w-[9.5rem] py-1.5 text-[0.8125rem]"
            />
          </label>
        </div>
      )}

      {active && (
        <Button type="button" size="sm" variant="ghost" onClick={reset}>
          <RotateCcw aria-hidden="true" />
          {t('reset')}
        </Button>
      )}

      {exportUrl && (
        <Button asChild size="sm" variant="secondary" className="sm:ml-auto">
          <a href={exportUrl} download>
            <Download aria-hidden="true" />
            {t('export')}
          </a>
        </Button>
      )}
    </>
  );
}
