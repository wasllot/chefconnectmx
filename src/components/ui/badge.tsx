import { cva, type VariantProps } from 'class-variance-authority';
import type { ComponentProps } from 'react';
import { cn } from './cn';

/**
 * Insignia de estado. Los tonos usan los colores de estado de la marca (02 §6.4), todos con contraste AA sobre su
 * fondo tenue; `gold` es el dorado de texto sobre claro (`brand-700`).
 */
export const badgeVariants = cva(
  'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap [&_svg]:size-3.5',
  {
    variants: {
      tone: {
        neutral: 'border-line bg-cream text-stone',
        gold: 'border-brand-200 bg-brand-50 text-brand-800',
        success: 'border-success/20 bg-success/8 text-success',
        warning: 'border-warning/25 bg-warning/8 text-warning',
        danger: 'border-danger/20 bg-danger/8 text-danger',
        info: 'border-info/20 bg-info/8 text-info',
        dark: 'border-night bg-night text-cream',
      },
      dot: { true: '', false: '' },
    },
    defaultVariants: { tone: 'neutral', dot: false },
  },
);

export type BadgeTone = NonNullable<VariantProps<typeof badgeVariants>['tone']>;

export function Badge({
  className,
  tone,
  dot,
  children,
  ...props
}: ComponentProps<'span'> & VariantProps<typeof badgeVariants>) {
  return (
    <span data-slot="badge" className={cn(badgeVariants({ tone, dot }), className)} {...props}>
      {dot && <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />}
      {children}
    </span>
  );
}
