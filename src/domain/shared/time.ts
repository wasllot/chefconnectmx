export const MS_PER_HOUR = 3_600_000;

export const addHours = (date: Date, hours: number): Date =>
  new Date(date.getTime() + hours * MS_PER_HOUR);

/**
 * Zona horaria operativa: hora del centro de México (Puerto Vallarta, Bahía de Banderas).
 * México eliminó el horario de verano en 2022, por lo que el desfase es fijo: UTC−6.
 * Si algún día se agregan otras zonas horarias, este es el único módulo que cambia.
 */
export const OPERATING_TIME_ZONE = 'America/Mexico_City';
export const OPERATING_UTC_OFFSET_MINUTES = -6 * 60;

export interface LocalDateTime {
  /** Fecha local en formato YYYY-MM-DD. */
  readonly date: string;
  /** Día de la semana ISO: 1 = lunes … 7 = domingo. */
  readonly isoWeekday: number;
  /** Minutos transcurridos desde la medianoche local. */
  readonly minutesOfDay: number;
}

export function toLocalDateTime(instant: Date): LocalDateTime {
  const shifted = new Date(instant.getTime() + OPERATING_UTC_OFFSET_MINUTES * 60_000);
  const pad = (n: number) => String(n).padStart(2, '0');
  const jsWeekday = shifted.getUTCDay(); // 0 = domingo
  return {
    date: `${shifted.getUTCFullYear()}-${pad(shifted.getUTCMonth() + 1)}-${pad(shifted.getUTCDate())}`,
    isoWeekday: jsWeekday === 0 ? 7 : jsWeekday,
    minutesOfDay: shifted.getUTCHours() * 60 + shifted.getUTCMinutes(),
  };
}

/** Convierte fecha ("YYYY-MM-DD") y hora ("HH:mm") locales a un instante UTC. */
export function fromLocalDateTime(date: string, time: string): Date | null {
  const dateMatch = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  const timeMatch = /^(\d{2}):(\d{2})$/.exec(time);
  if (!dateMatch || !timeMatch) return null;
  const [, y, mo, d] = dateMatch.map(Number) as [number, number, number, number];
  const [, h, mi] = timeMatch.map(Number) as [number, number, number];
  if (h > 23 || mi > 59) return null;
  const utc = Date.UTC(y, mo - 1, d, h, mi) - OPERATING_UTC_OFFSET_MINUTES * 60_000;
  const result = new Date(utc);
  // Rechaza fechas inexistentes (p. ej. 2027-02-31) que Date normalizaría en silencio.
  return toLocalDateTime(result).date === date ? result : null;
}
