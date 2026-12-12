import type { ReactNode } from 'react';
import { cn } from '@/components/ui/cn';

/**
 * Encabezado de cada pantalla del panel: antetítulo opcional, título, descripción y acciones a la derecha. Debajo
 * pueden ir pestañas de sección (`SectionTabs`).
 */
export function PageHeader({
  title,
  description,
  eyebrow,
  actions,
  children,
  className,
}: {
  title: ReactNode;
  description?: ReactNode;
  eyebrow?: ReactNode;
  actions?: ReactNode;
  children?: ReactNode;
  className?: string;
}) {
  return (
    <header className={cn('mb-6 lg:mb-8', className)}>
      <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
        <div className="min-w-0 max-w-3xl">
          {eyebrow && (
            <p className="mb-2 text-xs font-semibold tracking-[0.16em] text-brand-700 uppercase">
              {eyebrow}
            </p>
          )}
          <h1 className="text-[1.75rem] leading-tight font-semibold tracking-tight text-ink sm:text-[2rem]">
            {title}
          </h1>
          {description && (
            <p className="mt-2 text-[0.9375rem] leading-relaxed text-stone">{description}</p>
          )}
        </div>
        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
      </div>
      {children}
    </header>
  );
}

/** Título de un bloque dentro de una pantalla, con acción opcional. */
export function SectionTitle({
  title,
  description,
  action,
  id,
  as: Heading = 'h2',
}: {
  title: ReactNode;
  description?: ReactNode;
  action?: ReactNode;
  id?: string;
  as?: 'h2' | 'h3';
}) {
  return (
    <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div>
        <Heading id={id} className="text-lg font-semibold tracking-tight text-ink">
          {title}
        </Heading>
        {description && <p className="mt-1 text-sm text-stone">{description}</p>}
      </div>
      {action}
    </div>
  );
}
