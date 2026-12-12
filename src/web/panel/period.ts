import { addLocalDays, todayLocal } from '@/components/panel/format';
import { localDate, type SearchParams } from './table-query';

/**
 * Periodo de un tablero a partir de la URL (`from`/`to`, fechas locales de México). Por omisión, los últimos
 * `defaultDays` días que terminan hoy; un rango invertido o de más de 731 días vuelve al de por omisión.
 */
export function readPeriod(
  params: SearchParams,
  now: Date,
  defaultDays: number,
): { readonly from: string; readonly to: string; readonly today: string } {
  const today = todayLocal(now);
  const fallback = { from: addLocalDays(today, -(defaultDays - 1)), to: today, today };
  const from = localDate(params['from']);
  const to = localDate(params['to']);
  if (!from || !to || from > to) return fallback;
  const days = (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000;
  return days > 731 ? fallback : { from, to, today };
}
