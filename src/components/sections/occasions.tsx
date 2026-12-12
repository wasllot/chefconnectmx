import { BrandFrame } from '@/components/site/brand-frame';
import { HoverFollow } from '@/components/site/hover-follow';
import { Photo } from '@/components/site/photo';
import { Reveal } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { ListLink } from './types';

export interface OccasionsProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title: string;
  readonly intro?: string;
  /** Ocasiones: título, enlace a su landing, frase corta e imagen opcional. */
  readonly items: readonly ListLink[];
}

/**
 * Ocasiones (02 §6.6, sección 6): lista numerada con filetes en cols. 2–7 y, en escritorio, una imagen en arco pegajosa
 * en cols. 9–12 que cambia al pasar el cursor o enfocar cada ocasión. El texto siempre está visible (también en
 * táctil); la imagen es decorativa.
 */
export function Occasions({
  label,
  index,
  title,
  intro,
  items,
  background = 'bone',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: OccasionsProps) {
  const reveal = revealOf(animation);
  if (items.length === 0) return null;
  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid">
        <SectionHeading index={index} label={label} title={title} intro={intro} reveal={reveal} />
      </div>
      <div data-follow-root="" className="page-grid mt-(--section-y-s) items-start">
        <HoverFollow />
        <ol className="lg:col-span-6 lg:col-start-2">
          {items.map((item, i) => (
            <Reveal
              as="li"
              key={item.href}
              variant={reveal}
              index={i % 4}
              className="border-t border-(--tone-line) last:border-b"
            >
              <SmartLink href={item.href} className="group flex min-h-11 gap-5 py-6">
                <span data-follow="" className="contents">
                  <span className="numeral w-8 shrink-0 pt-1 text-sm text-(--tone-accent)">
                    {String(i + 1).padStart(2, '0')}
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block text-title font-semibold transition-colors duration-300 group-hover:text-(--tone-accent) group-focus-visible:text-(--tone-accent)">
                      {item.label}
                    </span>
                    {item.text && (
                      <span className="mt-2 block text-sm text-(--tone-muted)">{item.text}</span>
                    )}
                  </span>
                  <span
                    aria-hidden="true"
                    className="pt-1 text-(--tone-accent) transition-transform duration-500 ease-out-expo group-hover:translate-x-1.5"
                  >
                    <Arrow className="h-5 w-5" />
                  </span>
                </span>
              </SmartLink>
            </Reveal>
          ))}
        </ol>
        <div
          aria-hidden="true"
          className="hidden lg:sticky lg:top-[calc(var(--header-h)+2rem)] lg:col-span-4 lg:col-start-9 lg:block"
        >
          <div className="arch relative aspect-[3/4] overflow-hidden bg-night">
            {items.map((item, i) => (
              <div
                key={item.href}
                data-follow-image=""
                data-active={i === 0}
                className="absolute inset-0"
              >
                {item.image ? (
                  <Photo image={{ ...item.image, alt: '' }} sizes="(min-width: 1024px) 32vw, 1px" />
                ) : (
                  <BrandFrame monogram={String(i + 1).padStart(2, '0')} />
                )}
              </div>
            ))}
          </div>
        </div>
      </div>
    </Section>
  );
}
