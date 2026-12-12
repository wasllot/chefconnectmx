'use client';

import { cn } from '@/components/ui/cn';
import type { Rating } from '@/domain/seo/analysis/types';

export const RATING_COLOR: Readonly<Record<Rating, string>> = {
  good: 'bg-success',
  improvable: 'bg-warning',
  problem: 'bg-danger',
};

export const RATING_TEXT: Readonly<Record<Rating, string>> = {
  good: 'text-success',
  improvable: 'text-warning',
  problem: 'text-danger',
};

/**
 * Barra de longitud (caracteres o píxeles) con su calificación: verde en el rango ideal, naranja corto o largo, rojo
 * vacío o pasado del límite. El texto describe el estado para lectores de pantalla.
 */
export function LengthMeter({
  value,
  max,
  rating,
  label,
}: {
  value: number;
  /** Escala de la barra (el 100 %). */
  max: number;
  rating: Rating;
  /** «312 de 600 px · bien». */
  label: string;
}) {
  const percent = Math.min(100, Math.round((value / max) * 100));
  return (
    <div className="mt-2 flex items-center gap-3">
      <div
        className="h-1.5 flex-1 overflow-hidden rounded-full bg-bone"
        role="meter"
        aria-valuemin={0}
        aria-valuemax={max}
        aria-valuenow={Math.min(value, max)}
        aria-label={label}
      >
        <div
          className={cn(
            'h-full rounded-full transition-[width] duration-300',
            RATING_COLOR[rating],
          )}
          style={{ width: `${Math.max(percent, value > 0 ? 3 : 0)}%` }}
        />
      </div>
      <span
        className={cn('shrink-0 text-[0.6875rem] font-medium tabular-nums', RATING_TEXT[rating])}
      >
        {label}
      </span>
    </div>
  );
}
