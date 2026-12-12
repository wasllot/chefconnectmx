import { clsx } from 'clsx';
import { BrandFrame } from '@/components/site/brand-frame';
import { Photo } from '@/components/site/photo';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { StepsSync } from '@/components/site/steps-sync';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { CtaLink, TitledItem } from './types';

const COLUMNS = { 3: 'lg:grid-cols-3', 4: 'lg:grid-cols-4', 5: 'lg:grid-cols-5' } as const;

export interface StepsProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  /** 3 a 5 pasos. Con imágenes y `layout="sticky"`, la imagen del paso activo queda fija a la derecha. */
  readonly steps: readonly TitledItem[];
  /** Cierre emocional bajo los pasos. */
  readonly closing?: string;
  readonly cta?: CtaLink;
  /** `sticky`: texto que avanza + imagen pegajosa (escritorio). `columns`: pasos en columnas con filetes. */
  readonly layout?: 'sticky' | 'columns';
}

/**
 * Pasos numerados (02 §6.6, «Cómo funciona»). En `sticky`, numeral dorado en la columna de índice, cada paso en cols.
 * 2–6 y un panel de imagen pegajoso en cols. 8–12 que cruza al paso activo; un filete vertical marca el progreso. En
 * móvil los pasos se apilan con su imagen en línea. En `columns`, 3–5 columnas separadas por filetes.
 */
export function Steps({
  label,
  index,
  title,
  intro,
  steps,
  closing,
  cta,
  layout = 'sticky',
  background = 'charcoal',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: StepsProps) {
  const reveal = revealOf(animation);
  const animate = reveal !== 'none';
  const withImages = layout === 'sticky' && steps.some((step) => step.image !== undefined);

  return (
    <Section
      background={background}
      spacing={spacing}
      id={id}
      ruleTop={ruleTop}
      grain={background !== 'cream' && background !== 'bone'}
    >
      <div className="page-grid">
        <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
      </div>

      {withImages ? (
        <div data-steps="" className="page-grid relative mt-(--section-y-s)">
          <StepsSync />
          <div aria-hidden="true" className="relative hidden lg:col-span-1 lg:block">
            <span className="absolute inset-y-0 left-[0.6rem] w-px bg-(--tone-line)" />
            <span className="steps-progress absolute inset-y-0 left-[0.6rem] w-px bg-brand-500" />
          </div>
          <ol className="lg:col-span-5 lg:col-start-2">
            {steps.map((step, i) => (
              <li
                key={step.title}
                data-step=""
                data-active={i === 0}
                className="flex flex-col justify-center py-8 first:pt-0 lg:min-h-[52svh] lg:py-0"
              >
                <Reveal variant={reveal}>
                  <p className="numeral text-display-l text-(--tone-accent)">
                    {String(i + 1).padStart(2, '0')}
                  </p>
                  <h3 className="mt-5 font-display text-display-m font-light">{step.title}</h3>
                  <p className="measure mt-5 text-lead text-(--tone-muted)">{step.text}</p>
                  {step.link && (
                    <SmartLink href={step.link.href} className={`${ui.linkDraw} mt-6 min-h-11`}>
                      {step.link.label}
                      <Arrow />
                    </SmartLink>
                  )}
                </Reveal>
                {/* Móvil y tableta: la imagen del paso va en línea. */}
                <div className="mt-8 lg:hidden">
                  {step.image ? (
                    <Photo image={step.image} ratio="3/2" reveal={animate} sizes="92vw" />
                  ) : (
                    <BrandFrame ratio="3/2" reveal={animate} />
                  )}
                </div>
              </li>
            ))}
          </ol>
          <div className="hidden lg:col-span-5 lg:col-start-8 lg:block">
            <div className="sticky top-[calc(var(--header-h)+2rem)] aspect-[4/5] max-h-[calc(100svh-var(--header-h)-4rem)] w-full overflow-hidden bg-night">
              {steps.map((step, i) => (
                <div
                  key={step.title}
                  data-step-image=""
                  data-active={i === 0}
                  className="absolute inset-0"
                >
                  {step.image ? (
                    <Photo image={step.image} sizes="(min-width: 1024px) 40vw, 1px" />
                  ) : (
                    <BrandFrame />
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>
      ) : (
        <div className="page-wrap mt-(--section-y-s)">
          <ol
            className={clsx(
              'grid gap-x-(--grid-gap) gap-y-10 sm:grid-cols-2',
              COLUMNS[Math.min(Math.max(steps.length, 3), 5) as 3 | 4 | 5],
            )}
          >
            {steps.map((step, i) => (
              <Reveal
                as="li"
                key={step.title}
                variant={reveal}
                index={i}
                className="border-t border-(--tone-line) pt-6"
              >
                <p className="numeral text-display-m text-(--tone-accent)">
                  {String(i + 1).padStart(2, '0')}
                </p>
                <h3 className="mt-4 text-title">{step.title}</h3>
                <p className="mt-3 text-(--tone-muted)">{step.text}</p>
                {step.link && (
                  <SmartLink
                    href={step.link.href}
                    className={`${ui.linkDraw} mt-5 min-h-11 text-sm`}
                  >
                    {step.link.label}
                    <Arrow />
                  </SmartLink>
                )}
              </Reveal>
            ))}
          </ol>
        </div>
      )}

      {(closing || cta) && (
        <div className="page-grid mt-(--section-y-s)">
          <Reveal
            variant={reveal}
            className="flex flex-col gap-6 border-t border-(--tone-line) pt-8 lg:col-span-10 lg:col-start-2 lg:flex-row lg:items-center lg:justify-between"
          >
            {closing && <p className="measure font-display text-title font-light">{closing}</p>}
            {cta && (
              <SmartLink href={cta.href} className={ui.pillGold}>
                {cta.label}
                <Arrow />
              </SmartLink>
            )}
          </Reveal>
        </div>
      )}
    </Section>
  );
}
