import { BrandFrame } from '@/components/site/brand-frame';
import { Photo } from '@/components/site/photo';
import { Reveal, RevealText } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, revealOf, type SectionStyle } from './section';
import type { CtaLink, ImageRef } from './types';

export interface CtaProps extends SectionStyle {
  readonly label?: string;
  /** Título gigante de invitación. */
  readonly title: string;
  readonly text?: string;
  readonly primary: CtaLink;
  readonly secondary?: CtaLink;
  /** Foto en arco a la derecha (opcional). `null` explícito = marco de marca; sin la prop, no hay imagen. */
  readonly image?: ImageRef | null;
  /** Línea tranquilizadora bajo el botón ("Sin cargo hasta que el aliado acepta"). */
  readonly note?: string;
}

/**
 * Llamado a la acción (02 §6.6): título enorme alineado a la izquierda con el botón dorado; arco opcional a la derecha
 * para que la sección tenga tres capas (etiqueta + tipografía + imagen) y no quede como un bloque vacío.
 */
export function Cta({
  label,
  title,
  text,
  primary,
  secondary,
  image,
  note,
  background = 'charcoal',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: CtaProps) {
  const reveal = revealOf(animation);
  const animate = reveal !== 'none';
  const withImage = image !== undefined;
  return (
    <Section
      background={background}
      spacing={spacing}
      id={id}
      ruleTop={ruleTop}
      grain={background === 'night' || background === 'charcoal'}
    >
      <div className="page-grid items-center gap-y-10">
        <div
          className={withImage ? 'lg:col-span-7 lg:col-start-2' : 'lg:col-span-10 lg:col-start-2'}
        >
          {label && (
            <Reveal variant={animate ? 'fade' : 'none'}>
              <p className="label text-(--tone-accent)">{label}</p>
            </Reveal>
          )}
          <RevealText text={title} animate={animate} className="mt-5 font-display text-display-l" />
          {text && (
            <Reveal variant={reveal} index={1}>
              <p className="measure mt-6 text-lead text-(--tone-muted)">{text}</p>
            </Reveal>
          )}
          <Reveal
            variant={reveal}
            index={2}
            className="mt-9 flex flex-wrap items-center gap-x-8 gap-y-4"
          >
            <SmartLink href={primary.href} className={ui.pillGold}>
              {primary.label}
              <Arrow />
            </SmartLink>
            {secondary && (
              <SmartLink href={secondary.href} className={`${ui.linkDraw} min-h-11`}>
                {secondary.label}
              </SmartLink>
            )}
          </Reveal>
          {note && (
            <Reveal variant={reveal} index={3}>
              <p className="mt-5 text-sm text-(--tone-muted)">{note}</p>
            </Reveal>
          )}
        </div>
        {withImage && (
          <div className="w-[min(70%,22rem)] lg:col-span-3 lg:col-start-10 lg:w-full">
            {image ? (
              <Photo
                image={image}
                ratio="3/4"
                arch
                reveal={animate}
                sizes="(min-width: 1024px) 24vw, 70vw"
              />
            ) : (
              <BrandFrame ratio="3/4" arch reveal={animate} />
            )}
          </div>
        )}
      </div>
    </Section>
  );
}
