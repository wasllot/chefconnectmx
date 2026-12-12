import { clsx } from 'clsx';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { CtaLink, ListLink } from './types';

export interface ZonesProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  /** Zonas del catálogo (bloque dinámico): nombre y enlace a su landing. */
  readonly zones: readonly ListLink[];
  /** Zona actual (se marca con `aria-current`). */
  readonly currentHref?: string;
  readonly cta?: CtaLink;
}

/**
 * Zonas (02 §6.6, sección 7): lista continua grande con filetes, en dos columnas en escritorio; cada fila es un enlace
 * con numeral y una flecha que se llena de dorado. Sin mapa obligatorio.
 */
export function Zones({
  label,
  index,
  title,
  intro,
  zones,
  currentHref,
  cta,
  background = 'night',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: ZonesProps) {
  const reveal = revealOf(animation);
  if (zones.length === 0) return null;
  return (
    <Section
      background={background}
      spacing={spacing}
      id={id}
      ruleTop={ruleTop}
      grain={background === 'night' || background === 'charcoal'}
    >
      <div className="page-grid">
        <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
      </div>
      <div className="page-grid mt-(--section-y-s)">
        <ul className="grid gap-x-(--grid-gap) sm:grid-cols-2 lg:col-span-11 lg:col-start-2">
          {zones.map((zone, i) => {
            const current = zone.href === currentHref;
            return (
              <Reveal
                as="li"
                key={zone.href}
                variant={reveal}
                index={i % 4}
                className="border-t border-(--tone-line)"
              >
                <SmartLink
                  href={zone.href}
                  ariaCurrent={current ? 'page' : undefined}
                  className="group flex min-h-11 items-center gap-5 py-5 lg:py-6"
                >
                  <span className="numeral w-8 shrink-0 text-sm text-(--tone-accent)">
                    {String(i + 1).padStart(2, '0')}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span
                      className={clsx(
                        'block font-display text-display-m font-light transition-transform duration-500 ease-out-expo group-hover:translate-x-2 group-focus-visible:translate-x-2',
                        current && 'text-(--tone-accent)',
                      )}
                    >
                      {zone.label}
                    </span>
                    {zone.text && (
                      <span className="mt-1 block text-sm text-(--tone-muted)">{zone.text}</span>
                    )}
                  </span>
                  <span
                    aria-hidden="true"
                    className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-(--tone-line-strong) transition-colors duration-300 group-hover:border-brand-500 group-hover:bg-brand-500 group-hover:text-night group-focus-visible:border-brand-500 group-focus-visible:bg-brand-500 group-focus-visible:text-night"
                  >
                    <Arrow />
                  </span>
                </SmartLink>
              </Reveal>
            );
          })}
        </ul>
      </div>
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
