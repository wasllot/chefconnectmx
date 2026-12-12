import { OPERATING_TIME_ZONE } from '@/domain/shared/time';
import type { Money } from '@/domain/shared/money';
import type { Locale } from '@/domain/shared/types';

const intlLocale = (locale: Locale) => (locale === 'es' ? 'es-MX' : 'en-US');

/** Fecha y hora en la zona horaria operativa (centro de México), no la del servidor. */
export function formatDateTime(date: Date, locale: Locale): string {
  return new Intl.DateTimeFormat(intlLocale(locale), {
    dateStyle: 'full',
    timeStyle: 'short',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);
}

export function formatShortDateTime(date: Date, locale: Locale): string {
  return new Intl.DateTimeFormat(intlLocale(locale), {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);
}

export const formatPesos = (pesos: number, locale: Locale): string =>
  new Intl.NumberFormat(intlLocale(locale), {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 0,
  }).format(pesos);

/**
 * Precio para el sitio público: símbolo `$` (también en inglés) y sin centavos cuando son cero ("$1,450"); las páginas
 * añaden "MXN" en el texto. Solo presentación: los montos se calculan con `Money` (centavos enteros).
 */
export function formatMoney(money: Money, locale: Locale): string {
  const whole = money.cents % 100 === 0;
  return new Intl.NumberFormat(intlLocale(locale), {
    style: 'currency',
    currency: 'MXN',
    currencyDisplay: 'narrowSymbol',
    minimumFractionDigits: whole ? 0 : 2,
    maximumFractionDigits: 2,
  }).format(money.toPesos());
}
