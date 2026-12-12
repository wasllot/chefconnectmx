import { ArrowDownRight, ArrowUpRight, Minus, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/components/ui/cn';
import { Link } from '@/i18n/navigation';

/**
 * Tarjeta de indicador: cifra grande, variación contra el periodo anterior (verde si mejora, rojo si empeora, según
 * `goodWhen`) y una nota. La variación se anuncia con texto, no solo con color ni flecha.
 */
export function KpiCard({
  label,
  value,
  change,
  changeLabel,
  goodWhen = 'up',
  hint,
  icon: Icon,
  href,
  emphasis = false,
  children,
}: {
  label: string;
  value: ReactNode;
  /** Variación relativa (0.12 = +12 %); `null` = sin base para comparar. */
  change?: number | null | undefined;
  /** Texto accesible de la variación, p. ej. «+12 % vs. periodo anterior». */
  changeLabel?: string | undefined;
  goodWhen?: 'up' | 'down';
  hint?: ReactNode;
  icon?: LucideIcon | undefined;
  href?: string | undefined;
  emphasis?: boolean;
  children?: ReactNode;
}) {
  const direction =
    change === undefined || change === null
      ? null
      : change > 0.0005
        ? 'up'
        : change < -0.0005
          ? 'down'
          : 'flat';
  const good = direction === null || direction === 'flat' ? null : direction === goodWhen;
  const DeltaIcon =
    direction === 'up' ? ArrowUpRight : direction === 'down' ? ArrowDownRight : Minus;

  const body = (
    <>
      <div className="flex items-start justify-between gap-3">
        <p
          className={cn('text-[0.8125rem] font-medium', emphasis ? 'text-cream/80' : 'text-stone')}
        >
          {label}
        </p>
        {Icon && (
          <span
            aria-hidden="true"
            className={cn(
              'flex size-8 items-center justify-center rounded-lg',
              emphasis ? 'bg-brand-500/15 text-brand-300' : 'bg-brand-50 text-brand-700',
            )}
          >
            <Icon className="size-4" />
          </span>
        )}
      </div>
      <p
        className={cn(
          'mt-3 text-[1.875rem] leading-none font-semibold tracking-tight tabular-nums',
          emphasis ? 'text-cream' : 'text-ink',
        )}
      >
        {value}
      </p>
      <div className="mt-3 flex min-h-5 flex-wrap items-center gap-x-2 gap-y-1 text-xs">
        {direction !== null && changeLabel && (
          <span
            className={cn(
              'inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 font-semibold',
              emphasis
                ? good === null
                  ? 'bg-cream/10 text-cream/80'
                  : good
                    ? 'bg-success-on-dark/15 text-success-on-dark'
                    : 'bg-danger-on-dark/15 text-danger-on-dark'
                : good === null
                  ? 'bg-bone text-stone'
                  : good
                    ? 'bg-success/10 text-success'
                    : 'bg-danger/10 text-danger',
            )}
          >
            <DeltaIcon className="size-3.5" aria-hidden="true" />
            {changeLabel}
          </span>
        )}
        {hint && <span className={emphasis ? 'text-cream/70' : 'text-stone'}>{hint}</span>}
      </div>
      {children}
    </>
  );

  const classes = cn(
    'panel-kpi block rounded-2xl border p-5 transition-[border-color,box-shadow,transform] duration-200',
    emphasis
      ? 'tone-dark grain relative overflow-hidden border-night bg-night'
      : 'border-line bg-white',
    href &&
      'hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md focus-visible:-translate-y-0.5',
  );

  return href ? (
    <Link href={href} className={classes}>
      {body}
    </Link>
  ) : (
    <div className={classes}>{body}</div>
  );
}
