import { Check, Circle } from 'lucide-react';
import { cn } from '@/components/ui/cn';
import { Link } from '@/i18n/navigation';

export interface QualityItem {
  readonly key: string;
  readonly label: string;
  readonly done: boolean;
  /** Obligatorio para publicar (si no, es una sugerencia). */
  readonly required: boolean;
  readonly href: string;
}

/**
 * Medidor de calidad del perfil (A-10): anillo con el porcentaje cumplido y la lista de lo que falta, primero lo
 * obligatorio para publicar y luego las sugerencias. El porcentaje también va en texto (no solo en el anillo).
 */
export function QualityMeter({
  items,
  title,
  scoreLabel,
  requiredLabel,
  suggestedLabel,
}: {
  items: readonly QualityItem[];
  title: string;
  scoreLabel: (score: number) => string;
  requiredLabel: string;
  suggestedLabel: string;
}) {
  const score =
    items.length === 0
      ? 100
      : Math.round((items.filter((i) => i.done).length / items.length) * 100);
  const radius = 42;
  const circumference = 2 * Math.PI * radius;
  const sorted = [...items].sort(
    (a, b) => Number(a.done) - Number(b.done) || Number(b.required) - Number(a.required),
  );

  return (
    <div className="grid gap-6 sm:grid-cols-[auto_1fr] sm:items-center">
      <div className="relative mx-auto size-32">
        <svg viewBox="0 0 100 100" className="size-32 -rotate-90" aria-hidden="true">
          <circle
            cx="50"
            cy="50"
            r={radius}
            fill="none"
            stroke="currentColor"
            strokeWidth="8"
            className="text-bone"
          />
          <circle
            cx="50"
            cy="50"
            r={radius}
            fill="none"
            stroke="currentColor"
            strokeWidth="8"
            strokeLinecap="round"
            strokeDasharray={circumference}
            strokeDashoffset={circumference * (1 - score / 100)}
            className={score === 100 ? 'text-success' : 'text-brand-700'}
          />
        </svg>
        <div className="absolute inset-0 flex flex-col items-center justify-center">
          <span className="text-3xl font-semibold text-ink tabular-nums">{score}%</span>
        </div>
        <p className="sr-only">{scoreLabel(score)}</p>
      </div>
      <div>
        <p className="mb-3 text-sm font-semibold text-ink">{title}</p>
        <ul className="space-y-1.5">
          {sorted.map((item) => (
            <li key={item.key}>
              <Link
                href={item.href}
                className={cn(
                  'group flex min-h-10 items-center gap-3 rounded-lg px-2.5 py-1.5 text-sm transition-colors hover:bg-cream',
                  item.done ? 'text-stone' : 'text-ink',
                )}
              >
                {item.done ? (
                  <span className="flex size-5 items-center justify-center rounded-full bg-success text-white">
                    <Check className="size-3" aria-hidden="true" />
                  </span>
                ) : (
                  <Circle
                    className={cn('size-5', item.required ? 'text-danger' : 'text-stone/60')}
                    aria-hidden="true"
                  />
                )}
                <span className={cn('flex-1', item.done && 'line-through decoration-stone/40')}>
                  {item.label}
                </span>
                <span
                  className={cn(
                    'rounded-full px-2 py-0.5 text-[0.6875rem] font-semibold',
                    item.required ? 'bg-danger/8 text-danger' : 'bg-bone text-stone',
                    item.done && 'opacity-0',
                  )}
                >
                  {item.required ? requiredLabel : suggestedLabel}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}
