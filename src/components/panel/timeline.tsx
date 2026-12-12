import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/components/ui/cn';

export interface TimelineEntry {
  readonly id: string;
  readonly when: string;
  /** Fecha ISO para `<time dateTime>`. */
  readonly dateTime: string;
  readonly title: ReactNode;
  readonly description?: ReactNode;
  readonly meta?: ReactNode;
  readonly icon: LucideIcon;
  readonly tone?: 'neutral' | 'gold' | 'success' | 'warning' | 'danger' | 'info';
}

const TONES: Readonly<Record<NonNullable<TimelineEntry['tone']>, string>> = {
  neutral: 'bg-white text-stone ring-line',
  gold: 'bg-night text-brand-300 ring-night',
  success: 'bg-white text-success ring-success/30',
  warning: 'bg-white text-warning ring-warning/30',
  danger: 'bg-white text-danger ring-danger/30',
  info: 'bg-white text-info ring-info/30',
};

/** Línea de tiempo vertical (historial por folio): una lista ordenada con fecha legible por máquina. */
export function Timeline({ entries, label }: { entries: readonly TimelineEntry[]; label: string }) {
  return (
    <ol aria-label={label} className="relative space-y-0">
      {entries.map((entry, index) => {
        const Icon = entry.icon;
        const last = index === entries.length - 1;
        return (
          <li key={entry.id} className="relative flex gap-4 pb-6 last:pb-0">
            {!last && (
              <span
                aria-hidden="true"
                className="absolute top-9 bottom-0 left-[17px] w-px bg-gradient-to-b from-line to-line/40"
              />
            )}
            <span
              aria-hidden="true"
              className={cn(
                'relative z-10 flex size-9 shrink-0 items-center justify-center rounded-full ring-1',
                TONES[entry.tone ?? 'neutral'],
              )}
            >
              <Icon className="size-4" />
            </span>
            <div className="min-w-0 flex-1 pt-1">
              <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                <p className="text-sm font-semibold text-ink">{entry.title}</p>
                <time dateTime={entry.dateTime} className="text-xs text-stone tabular-nums">
                  {entry.when}
                </time>
              </div>
              {entry.description && (
                <div className="mt-1 text-sm leading-relaxed text-stone">{entry.description}</div>
              )}
              {entry.meta && <div className="mt-1.5 text-xs text-stone">{entry.meta}</div>}
            </div>
          </li>
        );
      })}
    </ol>
  );
}
