import { Money } from '@/domain/shared/money';
import { OPERATING_TIME_ZONE, toLocalDateTime } from '@/domain/shared/time';
import type { Locale } from '@/domain/shared/types';

/**
 * Formatos del panel (servidor y cliente): siempre en la zona horaria operativa (centro de México), nunca la del
 * navegador ni la del servidor.
 */
const intl = (locale: Locale) => (locale === 'es' ? 'es-MX' : 'en-US');

export const money = (value: Money | number, locale: Locale): string =>
  (typeof value === 'number' ? Money.fromCents(value) : value).format(locale);

/** Monto compacto para ejes y tarjetas: `$1.2 M`, `$84 k`. */
export function compactMoney(cents: number, locale: Locale): string {
  return new Intl.NumberFormat(intl(locale), {
    style: 'currency',
    currency: 'MXN',
    notation: 'compact',
    maximumFractionDigits: 1,
  }).format(cents / 100);
}

export const integer = (value: number, locale: Locale): string =>
  new Intl.NumberFormat(intl(locale)).format(value);

export const percent = (ratio: number | null, locale: Locale, digits = 0): string =>
  ratio === null
    ? '—'
    : new Intl.NumberFormat(intl(locale), {
        style: 'percent',
        maximumFractionDigits: digits,
      }).format(ratio);

export const decimal = (value: number | null, locale: Locale, digits = 1): string =>
  value === null
    ? '—'
    : new Intl.NumberFormat(intl(locale), {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
      }).format(value);

/** Duración legible desde minutos: `45 min`, `3 h 20 min`, `2 d 4 h`. */
export function duration(minutes: number | null, locale: Locale): string {
  if (minutes === null) return '—';
  const total = Math.max(0, Math.round(minutes));
  const days = Math.floor(total / 1440);
  const hours = Math.floor((total % 1440) / 60);
  const mins = total % 60;
  const d = locale === 'es' ? 'd' : 'd';
  if (days > 0) return hours > 0 ? `${days} ${d} ${hours} h` : `${days} ${d}`;
  if (hours > 0) return mins > 0 ? `${hours} h ${mins} min` : `${hours} h`;
  return `${mins} min`;
}

export function dateTime(date: Date, locale: Locale): string {
  return new Intl.DateTimeFormat(intl(locale), {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);
}

export function dateOnly(date: Date, locale: Locale): string {
  return new Intl.DateTimeFormat(intl(locale), {
    dateStyle: 'medium',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);
}

export function weekdayDate(date: Date, locale: Locale): string {
  return new Intl.DateTimeFormat(intl(locale), {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);
}

export function timeOnly(date: Date, locale: Locale): string {
  return new Intl.DateTimeFormat(intl(locale), {
    hour: 'numeric',
    minute: '2-digit',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);
}

/** Fecha local `YYYY-MM-DD` (para filtros y etiquetas de ejes) a texto corto: `12 ene`. */
export function shortLocalDate(isoDate: string, locale: Locale, withYear = false): string {
  const [y, m, d] = isoDate.split('-').map(Number) as [number, number, number];
  return new Intl.DateTimeFormat(intl(locale), {
    day: 'numeric',
    month: 'short',
    ...(withYear ? { year: 'numeric' } : {}),
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(y, m - 1, d)));
}

export function monthLabel(isoDate: string, locale: Locale): string {
  const [y, m] = isoDate.split('-').map(Number) as [number, number];
  return new Intl.DateTimeFormat(intl(locale), {
    month: 'short',
    year: '2-digit',
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(y, m - 1, 1)));
}

/** "hace 3 h" / "in 2 days" con `Intl.RelativeTimeFormat`. */
export function relative(date: Date, now: Date, locale: Locale): string {
  const diffMinutes = Math.round((date.getTime() - now.getTime()) / 60_000);
  const rtf = new Intl.RelativeTimeFormat(intl(locale), { numeric: 'auto' });
  const abs = Math.abs(diffMinutes);
  if (abs < 60) return rtf.format(diffMinutes, 'minute');
  if (abs < 48 * 60) return rtf.format(Math.round(diffMinutes / 60), 'hour');
  return rtf.format(Math.round(diffMinutes / 1440), 'day');
}

/** Hoy en México, `YYYY-MM-DD`. */
export const todayLocal = (now: Date): string => toLocalDateTime(now).date;

/** Suma días a una fecha local `YYYY-MM-DD`. */
export function addLocalDays(isoDate: string, days: number): string {
  const [y, m, d] = isoDate.split('-').map(Number) as [number, number, number];
  return new Date(Date.UTC(y, m - 1, d + days)).toISOString().slice(0, 10);
}

/** Variación relativa entre dos cifras (`null` si no hay base). */
export function delta(current: number, previous: number): number | null {
  if (previous === 0) return current === 0 ? 0 : null;
  return (current - previous) / previous;
}

/** Partes de una fecha para el bloque de calendario de una tarjeta: `vie` · `12` · `feb`. */
export function dayParts(
  date: Date,
  locale: Locale,
): { weekday: string; day: string; month: string } {
  const part = (options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(intl(locale), { ...options, timeZone: OPERATING_TIME_ZONE }).format(
      date,
    );
  return {
    weekday: part({ weekday: 'short' }).replace('.', ''),
    day: part({ day: 'numeric' }),
    month: part({ month: 'short' }).replace('.', ''),
  };
}
