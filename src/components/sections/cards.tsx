import { clsx } from 'clsx';
import { BrandFrame } from '@/components/site/brand-frame';
import { LineIcon } from '@/components/site/icons';
import { Photo } from '@/components/site/photo';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { CtaLink, TitledItem } from './types';

export interface CardsProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title?: string;
  readonly intro?: string;
  /** 2 a 4 elementos (icono de línea opcional, título, texto, enlace; imagen en `panels`). */
  readonly items: readonly TitledItem[];
  /**
   * `columns`: columnas separadas por filetes. `panels`: paneles verticales a sangre (80 svh) con foto o marco de
   * marca; toda la superficie es el enlace y la foto se acerca al pasar el cursor o con foco.
   */
  readonly layout?: 'columns' | 'panels';
  /** Columnas en escritorio (por defecto, una por elemento hasta 4). Con 6 elementos, 3 da dos filas parejas. */
  readonly columns?: 2 | 3 | 4;
  readonly cta?: CtaLink;
}

const COLUMNS = { 2: 'lg:grid-cols-2', 3: 'lg:grid-cols-3', 4: 'lg:grid-cols-4' } as const;

/** Tarjetas / columnas o paneles verticales (02 §6.6, sección 3 «Tipos de aliado»). Sin cajas ni sombras. */
export function Cards({
  label,
  index,
  title,
  intro,
  items,
  layout = 'columns',
  columns,
  cta,
  background = 'cream',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: CardsProps) {
  const reveal = revealOf(animation);
  const animate = reveal !== 'none';
  const count = columns ?? (Math.min(Math.max(items.length, 2), 4) as 2 | 3 | 4);

  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      {title && (
        <div className="page-grid">
          <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
        </div>
      )}

      {layout === 'panels' ? (
        <ul
          className={clsx(
            'grid gap-px bg-(--tone-line) sm:grid-cols-2',
            COLUMNS[count],
            title && 'mt-(--section-y-s)',
          )}
        >
          {items.map((item, i) => {
            const body = (
              <>
                <div className="absolute inset-0">
                  {item.image ? (
                    <Photo
                      image={{ ...item.image, alt: '' }}
                      sizes="(min-width: 1024px) 34vw, (min-width: 640px) 50vw, 100vw"
                      zoom
                    />
                  ) : (
                    <BrandFrame
                      icon={item.icon ? <LineIcon name={item.icon} /> : undefined}
                      className="zoom-media"
                    />
                  )}
                </div>
                <div className="absolute inset-0 bg-[linear-gradient(180deg,rgb(10_10_10/0.1)_25%,rgb(10_10_10/0.82)_80%)]" />
                <div className="tone-dark relative flex h-full flex-col justify-end p-(--page-margin) lg:p-8 xl:p-10">
                  <span className="numeral text-lg text-brand-400">
                    {String(i + 1).padStart(2, '0')}
                  </span>
                  <h3 className="mt-3 font-display text-display-m font-light text-cream">
                    {item.title}
                  </h3>
                  <span
                    aria-hidden="true"
                    className="mt-5 block h-px w-full origin-left scale-x-[0.18] bg-brand-500 transition-transform duration-700 ease-out-expo group-hover:scale-x-100 group-focus-visible:scale-x-100"
                  />
                  <p className="mt-5 max-w-[36ch] text-sm text-cream/80">{item.text}</p>
                  {item.link && (
                    <span className="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-brand-300">
                      {item.link.label}
                      <Arrow />
                    </span>
                  )}
                </div>
              </>
            );
            return (
              <Reveal
                as="li"
                key={item.title}
                variant={reveal === 'none' ? 'none' : 'fade'}
                index={i}
                className="relative h-[min(64svh,32rem)] overflow-hidden bg-night lg:h-[min(74svh,42rem)]"
              >
                {item.link ? (
                  <SmartLink
                    href={item.link.href}
                    className="group block h-full outline-offset-[-4px]"
                  >
                    {body}
                  </SmartLink>
                ) : (
                  <div className="group h-full">{body}</div>
                )}
              </Reveal>
            );
          })}
        </ul>
      ) : (
        <div className="page-wrap mt-(--section-y-s)">
          <ul className={clsx('grid gap-x-(--grid-gap) gap-y-10 sm:grid-cols-2', COLUMNS[count])}>
            {items.map((item, i) => (
              <Reveal
                as="li"
                key={item.title}
                variant={reveal}
                index={i}
                className="border-t border-(--tone-line) pt-6"
              >
                {item.icon && (
                  <span className="text-(--tone-accent)">
                    <LineIcon name={item.icon} />
                  </span>
                )}
                <h3 className={clsx('text-title', item.icon && 'mt-5')}>{item.title}</h3>
                <p className="mt-3 text-(--tone-muted)">{item.text}</p>
                {item.link && (
                  <SmartLink
                    href={item.link.href}
                    className={`${ui.linkDraw} mt-5 min-h-11 text-sm`}
                  >
                    {item.link.label}
                    <Arrow />
                  </SmartLink>
                )}
              </Reveal>
            ))}
          </ul>
        </div>
      )}

      {cta && (
        <div className="page-grid mt-(--section-y-s)">
          <Reveal variant={animate ? reveal : 'none'} className="lg:col-span-10 lg:col-start-2">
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
