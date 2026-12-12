import { clsx } from 'clsx';
import { AllyCard } from '@/components/site/ally-card';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { AllyCardData, CtaLink } from './types';

export interface FeaturedAlliesProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  /** Aliados ya cargados por la página (bloque dinámico del builder: tipo, zona y cantidad se resuelven fuera). */
  readonly allies: readonly AllyCardData[];
  readonly cta?: CtaLink;
  /** `editorial`: filas 5 + 3 + 4 / 4 + 4 + 4 con desfases. `grid`: cuadrícula regular de 3–4 por fila. */
  readonly layout?: 'editorial' | 'grid';
  /** Texto si no hay aliados (la sección no se pinta si no se da). */
  readonly emptyText?: string;
}

const EDITORIAL = [
  'lg:col-span-5',
  'lg:col-span-3 lg:mt-[9vw]',
  'lg:col-span-4 lg:mt-[4vw]',
  'lg:col-span-4',
  'lg:col-span-4 lg:mt-[5vw]',
  'lg:col-span-4',
] as const;
const EDITORIAL_SIZES = [
  '(min-width: 1024px) 40vw, 80vw',
  '(min-width: 1024px) 24vw, 80vw',
  '(min-width: 1024px) 32vw, 80vw',
] as const;

/**
 * Aliados destacados (02 §6.6, sección 4): etiqueta + filete, tarjetas 4:5 en filas asimétricas. En móvil, riel con
 * `scroll-snap` que sangra por la derecha.
 */
export function FeaturedAllies({
  label,
  index,
  title,
  intro,
  allies,
  cta,
  layout = 'editorial',
  emptyText,
  background = 'cream',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: FeaturedAlliesProps) {
  const reveal = revealOf(animation);
  if (allies.length === 0 && !emptyText) return null;

  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid">
        <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
      </div>

      {allies.length === 0 ? (
        <div className="page-grid mt-10">
          <p className="text-lead text-(--tone-muted) lg:col-span-8 lg:col-start-2">{emptyText}</p>
        </div>
      ) : layout === 'editorial' ? (
        <ul className="no-scrollbar mt-(--section-y-s) flex snap-x snap-mandatory gap-(--grid-gap) overflow-x-auto px-(--page-margin) pb-2 lg:mx-auto lg:grid lg:max-w-(--page-max) lg:grid-cols-12 lg:items-start lg:gap-y-16 lg:overflow-visible">
          {allies.slice(0, 6).map((ally, i) => (
            <li
              key={ally.id}
              className={clsx(
                'w-[78vw] max-w-[24rem] shrink-0 snap-start scroll-ml-(--page-margin) lg:w-auto lg:max-w-none',
                EDITORIAL[i],
              )}
            >
              <AllyCard
                ally={ally}
                size={i === 0 ? 'lg' : 'md'}
                index={i}
                reveal={reveal}
                sizes={EDITORIAL_SIZES[i] ?? '(min-width: 1024px) 32vw, 80vw'}
              />
            </li>
          ))}
        </ul>
      ) : (
        <div className="page-wrap mt-(--section-y-s)">
          <ul className="grid gap-x-(--grid-gap) gap-y-12 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {allies.map((ally, i) => (
              <li key={ally.id}>
                <AllyCard ally={ally} index={i % 4} reveal={reveal} />
              </li>
            ))}
          </ul>
        </div>
      )}

      {cta && (
        <div className="page-grid mt-(--section-y-s)">
          <Reveal variant={reveal} className="lg:col-span-10 lg:col-start-2">
            <SmartLink href={cta.href} className={ui.pillOutline}>
              {cta.label}
              <Arrow />
            </SmartLink>
          </Reveal>
        </div>
      )}
    </Section>
  );
}
