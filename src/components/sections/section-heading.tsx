import { clsx } from 'clsx';
import { Reveal, RevealText, Rule, type RevealVariant } from '@/components/site/reveal';

/**
 * Encabezado de sección (02 §6.2): numeral en la columna de índice (col. 1), etiqueta y título grande en cols. 2–10 con
 * máscara de revelado, entradilla opcional y un filete que cruza la rejilla. Se usa dentro de un `page-grid`.
 * El numeral ocupa la columna izquierda para que nunca quede vacía.
 */
export function SectionHeading({
  index,
  label,
  title,
  intro,
  id,
  reveal = 'slide',
  size = 'l',
  as = 'h2',
  rule = true,
  className,
}: {
  /** Número de sección ("01"), opcional. */
  index?: string;
  label?: string;
  title: string;
  intro?: string;
  /** `id` del título (para `aria-labelledby` de la sección). */
  id?: string;
  reveal?: RevealVariant;
  /** `l` = display-l (por defecto) · `m` = display-m. */
  size?: 'l' | 'm';
  as?: 'h1' | 'h2';
  rule?: boolean;
  className?: string;
}) {
  const animate = reveal !== 'none';
  return (
    <div className={clsx('grid grid-cols-subgrid gap-y-4', className)}>
      {rule && <Rule animate={animate} className="col-span-full mb-1" />}
      {index && (
        <Reveal variant={animate ? 'fade' : 'none'} className="hidden pt-1 lg:col-span-1 lg:block">
          <span aria-hidden="true" className="numeral text-xl text-(--tone-accent)">
            {index}
          </span>
        </Reveal>
      )}
      <div className="col-span-full lg:col-span-9 lg:col-start-2">
        {(label || index) && (
          <Reveal
            variant={animate ? 'fade' : 'none'}
            className={clsx('mb-4 flex items-baseline gap-3', !label && 'lg:hidden')}
          >
            {index && (
              <span aria-hidden="true" className="numeral text-base text-(--tone-accent) lg:hidden">
                {index}
              </span>
            )}
            {label && <span className="label text-(--tone-accent)">{label}</span>}
          </Reveal>
        )}
        <RevealText
          as={as}
          id={id}
          text={title}
          animate={animate}
          className={clsx(
            'font-display',
            size === 'l' ? 'text-display-l' : 'text-display-m font-light',
          )}
        />
        {intro && (
          <Reveal variant={reveal} index={1}>
            <p className="measure mt-5 text-lead text-(--tone-muted)">{intro}</p>
          </Reveal>
        )}
      </div>
    </div>
  );
}
