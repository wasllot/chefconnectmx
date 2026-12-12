import { clsx } from 'clsx';
import type { ReactNode } from 'react';
import { BrandFrame } from '@/components/site/brand-frame';
import { Photo, type FrameRatio } from '@/components/site/photo';
import { Reveal, RevealText } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import type { CtaLink, ImageRef } from './types';

export interface TextImageProps extends SectionStyle {
  readonly label?: string;
  readonly title: string;
  /** Párrafos (cada elemento es un párrafo). */
  readonly paragraphs?: readonly string[];
  /** Cuerpo ya pintado en lugar de `paragraphs` (texto enriquecido del builder, saneado al pintar). */
  readonly body?: ReactNode;
  /** Lista corta bajo los párrafos (beneficios, requisitos). */
  readonly bullets?: readonly string[];
  readonly primaryCta?: CtaLink;
  readonly secondaryCta?: CtaLink;
  /** Foto principal. Sin foto: marco de marca. */
  readonly image?: ImageRef | null;
  /** Segunda foto 3:2 bajo el texto (composición escalonada). */
  readonly secondaryImage?: ImageRef | null;
  /** Lado de la imagen principal. */
  readonly imageSide?: 'right' | 'left';
  /** Proporción de la imagen principal. */
  readonly ratio?: Extract<FrameRatio, '4/5' | '3/2' | '1/1' | '5/4'>;
  /** Imagen en arco (solo para el cierre / invitación). */
  readonly arch?: boolean;
  /** Desfase vertical de la imagen respecto del texto (asimetría). */
  readonly offset?: boolean;
}

/**
 * Texto e imagen asimétricos (02 §6.2): texto en cols. 2–6 y foto en cols. 7–12, desfasada hacia abajo; una segunda
 * foto 3:2 opcional bajo el texto. `imageSide="left"` invierte la composición. Nunca 50/50 centrado.
 */
export function TextImage({
  label,
  title,
  paragraphs = [],
  body,
  bullets = [],
  primaryCta,
  secondaryCta,
  image = null,
  secondaryImage = null,
  imageSide = 'right',
  ratio = '4/5',
  arch = false,
  offset = true,
  background = 'cream',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: TextImageProps) {
  const reveal = revealOf(animation);
  const animate = reveal !== 'none';
  const left = imageSide === 'left';
  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className="page-grid items-start gap-y-12">
        <div
          className={clsx(
            'sm:col-span-6 lg:row-start-1',
            left ? 'lg:col-span-5 lg:col-start-8' : 'lg:col-span-5 lg:col-start-2',
          )}
        >
          {label && (
            <Reveal variant={animate ? 'fade' : 'none'}>
              <p className="label text-(--tone-accent)">{label}</p>
            </Reveal>
          )}
          <RevealText
            text={title}
            animate={animate}
            className="mt-5 font-display text-display-m font-light"
          />
          {body ? (
            <Reveal variant={reveal} index={1} className="mt-5">
              {body}
            </Reveal>
          ) : (
            paragraphs.map((paragraph, index) => (
              <Reveal key={index} variant={reveal} index={index + 1}>
                <p className="mt-5 text-(--tone-muted) first-of-type:text-lead">{paragraph}</p>
              </Reveal>
            ))
          )}
          {bullets.length > 0 && (
            <ul className="mt-7 border-t border-(--tone-line)">
              {bullets.map((bullet, index) => (
                <Reveal
                  as="li"
                  key={bullet}
                  variant={reveal}
                  index={index}
                  className="flex gap-4 border-b border-(--tone-line) py-3.5 text-sm"
                >
                  <span className="numeral pt-0.5 text-(--tone-accent)">
                    {String(index + 1).padStart(2, '0')}
                  </span>
                  <span>{bullet}</span>
                </Reveal>
              ))}
            </ul>
          )}
          {(primaryCta || secondaryCta) && (
            <Reveal variant={reveal} className="mt-9 flex flex-wrap items-center gap-x-8 gap-y-4">
              {primaryCta && (
                <SmartLink href={primaryCta.href} className={ui.pillGold}>
                  {primaryCta.label}
                  <Arrow />
                </SmartLink>
              )}
              {secondaryCta && (
                <SmartLink href={secondaryCta.href} className={`${ui.linkDraw} min-h-11`}>
                  {secondaryCta.label}
                </SmartLink>
              )}
            </Reveal>
          )}
          {secondaryImage && (
            <div className="mt-12 hidden w-4/5 lg:block">
              <Photo
                image={secondaryImage}
                ratio="3/2"
                reveal={animate}
                zoom
                sizes="(min-width: 1024px) 30vw, 1px"
              />
            </div>
          )}
        </div>

        <div
          className={clsx(
            'sm:col-span-8 lg:row-start-1',
            left ? 'lg:col-span-6 lg:col-start-1' : 'lg:col-span-5 lg:col-start-8',
            offset && 'lg:mt-[8vw]',
          )}
        >
          {image ? (
            <Photo
              image={image}
              ratio={ratio}
              arch={arch}
              reveal={animate}
              sizes="(min-width: 1024px) 42vw, (min-width: 640px) 80vw, 92vw"
            />
          ) : (
            <BrandFrame ratio={ratio} arch={arch} reveal={animate} />
          )}
        </div>
      </div>
    </Section>
  );
}
