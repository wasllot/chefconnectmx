import type { ReactNode } from 'react';
import { cn } from '@/components/ui/cn';

export interface BarListItem {
  readonly key: string;
  readonly label: ReactNode;
  readonly value: number;
  /** Texto de la cifra (formateado). */
  readonly display: string;
  readonly secondary?: ReactNode;
}

/**
 * Barras horizontales de una sola medida (cortes por zona o tipo, embudo, distribución de calificaciones). Es HTML
 * puro: una lista con la etiqueta y la cifra siempre visibles (nunca solo color), barras finas con extremo
 * redondeado y un tono dorado; se lee igual sin CSS.
 */
export function BarList({
  items,
  label,
  emptyLabel,
  tone = 'gold',
}: {
  items: readonly BarListItem[];
  label: string;
  emptyLabel?: string;
  tone?: 'gold' | 'dark';
}) {
  const max = Math.max(1, ...items.map((item) => item.value));
  if (items.length === 0) {
    return <p className="py-6 text-center text-sm text-stone">{emptyLabel}</p>;
  }
  return (
    <ul aria-label={label} className="space-y-3">
      {items.map((item) => (
        <li key={item.key}>
          <div className="mb-1.5 flex items-baseline justify-between gap-3 text-sm">
            <span className="min-w-0 truncate font-medium text-ink">{item.label}</span>
            <span className="shrink-0 font-semibold text-ink tabular-nums">{item.display}</span>
          </div>
          <div className="h-2 overflow-hidden rounded-full bg-bone/70" aria-hidden="true">
            <div
              className={cn(
                'h-full rounded-full',
                tone === 'gold' ? 'bg-gradient-to-r from-brand-700 to-brand-500' : 'bg-night',
              )}
              style={{ width: `${Math.max(2, (item.value / max) * 100)}%` }}
            />
          </div>
          {item.secondary && <p className="mt-1 text-xs text-stone">{item.secondary}</p>}
        </li>
      ))}
    </ul>
  );
}

export interface FunnelStage {
  readonly key: string;
  readonly label: string;
  readonly value: number;
  readonly display: string;
  /** Conversión desde la etapa anterior, ya formateada (`82 %`). */
  readonly conversion?: string;
}

/**
 * Embudo solicitud → aceptada → pagada → realizada: barras escalonadas proporcionales a la primera etapa, con la
 * conversión entre etapas escrita (no inferida del ancho).
 */
export function Funnel({ stages, label }: { stages: readonly FunnelStage[]; label: string }) {
  const top = Math.max(1, stages[0]?.value ?? 0);
  return (
    <ol aria-label={label} className="space-y-2.5">
      {stages.map((stage, index) => (
        <li key={stage.key} className="grid grid-cols-[minmax(6.5rem,8rem)_1fr] items-center gap-3">
          <div>
            <p className="text-sm font-medium text-ink">{stage.label}</p>
            {index > 0 && stage.conversion && (
              <p className="text-xs text-stone">{stage.conversion}</p>
            )}
          </div>
          <div className="relative h-10 overflow-hidden rounded-lg bg-bone/60">
            <div
              aria-hidden="true"
              className="absolute inset-y-0 left-0 rounded-lg bg-night"
              style={{
                width: `${Math.max(3, (stage.value / top) * 100)}%`,
                opacity: 1 - index * 0.14,
              }}
            />
            <span className="relative z-10 flex h-full items-center px-3 text-sm font-semibold text-brand-300 tabular-nums mix-blend-normal">
              <span className="rounded bg-night/90 px-1.5 py-0.5">{stage.display}</span>
            </span>
          </div>
        </li>
      ))}
    </ol>
  );
}
