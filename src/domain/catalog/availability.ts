/** Ventana semanal en la que el aliado trabaja (hora local; lunes = 1 … domingo = 7). */
export interface WeeklyWindow {
  readonly isoWeekday: number;
  readonly startMinute: number;
  readonly endMinute: number;
}

/** "HH:mm" → minutos desde la medianoche (acepta "24:00"). */
export function parseTimeOfDay(value: string): number | null {
  const match = /^(\d{2}):(\d{2})(?::\d{2})?$/.exec(value);
  if (!match) return null;
  const minutes = Number(match[1]) * 60 + Number(match[2]);
  return minutes <= 24 * 60 ? minutes : null;
}

/** Minutos desde la medianoche → "HH:mm" (1440 → "24:00"). */
export function formatTimeOfDay(minutes: number): string {
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}
