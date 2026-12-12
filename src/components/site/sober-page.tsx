import { clsx } from 'clsx';
import type { ReactNode } from 'react';
import { Link } from '@/i18n/navigation';
import { CheckIcon } from './ally-card';

/**
 * Marco sobrio para reserva, cuentas, legales y alta de aliados (02 §6.1, principio 7: "el flujo de reserva y pago es
 * sobrio y rápido"): sin animaciones de entrada, sin paralaje. Etiqueta en la columna de índice y el contenido alineado
 * a la izquierda sobre la rejilla (nunca una caja centrada con aire alrededor).
 */
export function SoberPage({
  label,
  title,
  intro,
  back,
  aside,
  width = 'medium',
  children,
}: {
  label?: string;
  title: string;
  intro?: ReactNode;
  back?: { href: string; label: string };
  /** Columna lateral (resumen, ayuda). En escritorio va en cols. 10–12. */
  aside?: ReactNode;
  /** Ancho del contenido: `narrow` (formularios), `medium` (detalle), `wide` (reserva). */
  width?: 'narrow' | 'medium' | 'wide';
  children: ReactNode;
}) {
  const content = {
    narrow: 'lg:col-span-6 lg:col-start-2',
    medium: aside ? 'lg:col-span-7 lg:col-start-2' : 'lg:col-span-8 lg:col-start-2',
    wide: 'lg:col-span-11 lg:col-start-2',
  }[width];
  return (
    <div className="tone-light bg-cream">
      <div className="page-grid gap-y-8 pt-10 pb-(--section-y) lg:pt-14">
        <div className="lg:col-span-11 lg:col-start-2">
          {back && (
            <Link
              href={back.href}
              className="link-draw mb-5 inline-flex min-h-11 items-center gap-2 text-sm text-(--tone-muted) hover:text-(--tone-fg)"
            >
              <span aria-hidden="true">←</span> {back.label}
            </Link>
          )}
          {label && <p className="label text-(--tone-accent)">{label}</p>}
          <h1 className="mt-3 font-display text-display-m font-light">{title}</h1>
          {intro && <div className="measure mt-4 text-(--tone-muted)">{intro}</div>}
          <span aria-hidden="true" className="mt-8 block h-px w-full bg-(--tone-line)" />
        </div>
        <div className={content}>{children}</div>
        {aside && <aside className="lg:col-span-3 lg:col-start-10">{aside}</aside>}
      </div>
    </div>
  );
}

/**
 * Marco de las cuentas (iniciar sesión, crear cuenta, recuperar contraseña): panel carbón con la marca y tres
 * garantías a la izquierda, formulario a la derecha. En móvil, solo una franja con el título encima del formulario.
 */
export function AuthShell({
  label,
  title,
  facts,
  children,
}: {
  label: string;
  title: string;
  facts: readonly string[];
  children: ReactNode;
}) {
  return (
    <div className="grid lg:min-h-[calc(100svh-var(--header-h)-var(--announce-h))] lg:grid-cols-12">
      <aside className="tone-dark grain relative flex flex-col justify-between gap-10 bg-charcoal px-(--page-margin) py-10 lg:col-span-5 lg:py-16">
        <div>
          <p className="label text-brand-400">{label}</p>
          <p className="mt-4 max-w-[18ch] font-display text-display-m font-light text-cream">
            {title}
          </p>
        </div>
        <ul className="hidden space-y-4 border-t border-cream/15 pt-8 lg:block">
          {facts.map((fact) => (
            <li key={fact} className="flex gap-3 text-sm text-cream/80">
              <CheckIcon className="mt-0.5 h-4 w-4 shrink-0 text-brand-400" />
              {fact}
            </li>
          ))}
        </ul>
      </aside>
      <div className={clsx('bg-cream px-(--page-margin) py-10 lg:col-span-7 lg:py-16 xl:pl-24')}>
        <div className="w-full max-w-lg">{children}</div>
      </div>
    </div>
  );
}
