'use client';

import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useMemo, useState } from 'react';
import { cn } from '@/components/ui/cn';
import {
  addDaysToDate,
  dayStatus,
  isoWeekdayOf,
  type AllyAvailability,
  type DayStatus,
} from '@/domain/booking/operations';
import type { Locale } from '@/domain/shared/types';

const STATUS_STYLE: Readonly<Record<DayStatus, string>> = {
  available:
    'border-brand-300 bg-white font-semibold text-ink hover:border-brand-700 hover:bg-brand-50',
  off: 'border-transparent bg-transparent text-stone/45',
  blocked: 'border-transparent bg-bone text-stone/60 line-through',
  full: 'border-warning/20 bg-warning/5 text-warning/70',
  busy: 'border-warning/20 bg-warning/5 text-warning/70',
  unavailable: 'border-transparent bg-transparent text-stone/35',
};

const LEGEND: readonly DayStatus[] = ['available', 'off', 'blocked', 'full', 'busy'];

/** Días ISO como claves de los textos (`bookingOps.availability.weekdays.1` = lunes). */
export const WEEKDAY_KEYS = ['1', '2', '3', '4', '5', '6', '7'] as const;

const monthOf = (date: string) => date.slice(0, 7);

function addMonths(month: string, delta: number): string {
  const [y, m] = month.split('-').map(Number) as [number, number];
  const date = new Date(Date.UTC(y, m - 1 + delta, 1));
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
}

function longDate(date: string, locale: Locale): string {
  const [y, m, d] = date.split('-').map(Number) as [number, number, number];
  return new Intl.DateTimeFormat(locale === 'es' ? 'es-MX' : 'en-US', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(y, m - 1, d)));
}

function monthTitle(month: string, locale: Locale): string {
  const [y, m] = month.split('-').map(Number) as [number, number];
  return new Intl.DateTimeFormat(locale === 'es' ? 'es-MX' : 'en-US', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(y, m - 1, 1)));
}

/**
 * Calendario mensual de disponibilidad del aliado para el formulario de reserva: qué días atiende, cuáles bloqueó, las
 * semanas completas y los días sin horarios libres para la duración del paquete. Elegir un día disponible fija la fecha
 * del formulario. Es una guía: la API vuelve a validar al enviar.
 */
export function AvailabilityCalendar({
  availability,
  durationMinutes,
  value,
  onChange,
  allyName,
  locale,
}: {
  availability: AllyAvailability;
  durationMinutes: number;
  value: string;
  onChange: (date: string) => void;
  allyName: string;
  locale: Locale;
}) {
  const t = useTranslations('bookingOps.availability');
  const first = monthOf(availability.from);
  const last = monthOf(availability.to);
  const [month, setMonth] = useState(() =>
    value && monthOf(value) >= first && monthOf(value) <= last ? monthOf(value) : first,
  );

  const cells = useMemo(() => {
    const start = `${month}-01`;
    const leading = isoWeekdayOf(start) - 1;
    const days: Array<{ date: string; status: DayStatus } | null> = Array.from(
      { length: leading },
      () => null,
    );
    for (let date = start; monthOf(date) === month; date = addDaysToDate(date, 1)) {
      days.push({ date, status: dayStatus(availability, date, durationMinutes) });
    }
    return days;
  }, [availability, durationMinutes, month]);

  return (
    <div className="rounded-lg border border-ink/10 bg-cream/60 p-4">
      <div className="mb-3 flex items-center justify-between gap-2">
        <button
          type="button"
          onClick={() => setMonth(addMonths(month, -1))}
          disabled={month <= first}
          aria-label={t('previousMonth')}
          className="inline-flex size-9 items-center justify-center rounded-full border border-ink/15 bg-white text-ink disabled:opacity-40"
        >
          <ChevronLeft className="size-4" aria-hidden="true" />
        </button>
        <p className="text-sm font-semibold text-ink capitalize" aria-live="polite">
          {monthTitle(month, locale)}
        </p>
        <button
          type="button"
          onClick={() => setMonth(addMonths(month, 1))}
          disabled={month >= last}
          aria-label={t('nextMonth')}
          className="inline-flex size-9 items-center justify-center rounded-full border border-ink/15 bg-white text-ink disabled:opacity-40"
        >
          <ChevronRight className="size-4" aria-hidden="true" />
        </button>
      </div>

      <div role="group" aria-label={t('calendarLabel', { ally: allyName })}>
        <div className="grid grid-cols-7 gap-1 text-center" aria-hidden="true">
          {WEEKDAY_KEYS.map((weekday) => (
            <span
              key={weekday}
              className="pb-1 text-[0.6875rem] font-semibold text-stone uppercase"
            >
              {t(`weekdays.${weekday}`)}
            </span>
          ))}
        </div>
        <div className="grid grid-cols-7 gap-1">
          {cells.map((cell, index) =>
            cell === null ? (
              <span key={`empty-${index}`} aria-hidden="true" />
            ) : (
              <button
                key={cell.date}
                type="button"
                disabled={cell.status !== 'available'}
                aria-pressed={cell.date === value}
                aria-label={t('dayLabel', {
                  date: longDate(cell.date, locale),
                  status: t(`legend.${cell.status}`),
                })}
                title={t(`legend.${cell.status}`)}
                onClick={() => onChange(cell.date)}
                className={cn(
                  'flex aspect-square min-h-9 items-center justify-center rounded-md border text-sm tabular-nums transition-colors disabled:cursor-not-allowed',
                  cell.date === value
                    ? 'border-night bg-night font-semibold text-cream'
                    : STATUS_STYLE[cell.status],
                )}
              >
                {Number(cell.date.slice(8, 10))}
              </button>
            ),
          )}
        </div>
      </div>

      <ul
        aria-label={t('legendTitle')}
        className="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-stone"
      >
        {LEGEND.map((status) => (
          <li key={status} className="inline-flex items-center gap-1.5">
            <span
              aria-hidden="true"
              className={cn('inline-block size-3 rounded-sm border', STATUS_STYLE[status])}
            />
            {t(`legend.${status}`)}
          </li>
        ))}
      </ul>
      {value && (
        <p className="mt-2 text-xs font-medium text-ink" aria-live="polite">
          {t('selected', { date: longDate(value, locale) })}
        </p>
      )}
    </div>
  );
}
