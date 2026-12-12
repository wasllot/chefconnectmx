import { clsx } from 'clsx';
import type { ReactNode } from 'react';
import { Reveal, type RevealVariant } from './reveal';

export interface SpecItem {
  readonly label: string;
  readonly value: ReactNode;
}

/**
 * Ficha técnica (02 §6.6, patrón Rossini): lista `dl` con la etiqueta en MAYÚSCULAS pequeñas y el valor a la derecha,
 * un filete bajo cada fila. Para el perfil del aliado (oficio, zonas, precio por persona, invitados, idiomas…).
 */
export function SpecList({
  items,
  reveal = 'slide',
  className,
}: {
  items: readonly SpecItem[];
  reveal?: RevealVariant;
  className?: string;
}) {
  return (
    <dl className={clsx('border-t border-(--tone-line)', className)}>
      {items.map((item, index) => (
        <Reveal
          key={item.label}
          variant={reveal}
          index={Math.min(index, 6)}
          className="grid grid-cols-[minmax(7.5rem,0.8fr)_1.6fr] gap-4 border-b border-(--tone-line) py-4"
        >
          <dt className="label pt-1 text-(--tone-accent)">{item.label}</dt>
          <dd className="text-[0.9375rem]">{item.value}</dd>
        </Reveal>
      ))}
    </dl>
  );
}
