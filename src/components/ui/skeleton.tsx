import type { ComponentProps } from 'react';
import { cn } from './cn';

/** Bloque de carga con brillo suave (se detiene con `prefers-reduced-motion`). Oculto a los lectores de pantalla. */
export function Skeleton({ className, ...props }: ComponentProps<'div'>) {
  return (
    <div
      aria-hidden="true"
      data-slot="skeleton"
      className={cn('panel-skeleton rounded-lg bg-bone/70', className)}
      {...props}
    />
  );
}
