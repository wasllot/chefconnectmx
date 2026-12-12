import { clsx } from 'clsx';
import type { ReactNode } from 'react';
import { BrandFrame } from '@/components/site/brand-frame';
import { Photo } from '@/components/site/photo';
import { Reveal, RevealText } from '@/components/site/reveal';
import { Arrow, SmartLink } from '@/components/site/smart-link';
import { ui } from '@/components/ui';
import { Section, isDark, type SectionBackground } from './section';
import type { CtaLink, ImageRef } from './types';

export interface EditorialHeroProps {
  /** Etiqueta en dorado sobre el título. */
  readonly label?: string;
  /** H1 de la página. */
  readonly title: string;
  readonly intro?: string;
  /** Fondo: `night` (por defecto), `charcoal` o `cream`. */
  readonly background?: Extract<SectionBackground, 'night' | 'charcoal' | 'cream'>;
  /**
   * Imagen: `arch` = arco en cols. 9–12 (con el texto a la izquierda) · `band` = banda 21:9 a sangre bajo el texto ·
   * `none` = solo texto (el título crece y ocupa más columnas).
   */
  readonly imageLayout?: 'arch' | 'band' | 'none';
  /** Foto. Con `imageLayout="arch"` y sin foto se usa el marco de marca. */
  readonly image?: ImageRef | null;
  /** Contenido propio en lugar de la imagen del arco (p. ej. el retrato del perfil con su transición). */
  readonly media?: ReactNode;
  readonly primaryCta?: CtaLink;
  readonly secondaryCta?: CtaLink;
  /** Enlace "volver" sobre la etiqueta. */
  readonly back?: CtaLink;
  /** Datos bajo la entradilla (metadatos, chips, insignias). */
  readonly children?: ReactNode;
  /** Bajo el encabezado transparente: deja el espacio del encabezado arriba. */
  readonly underHeader?: boolean;
  readonly id?: string;
}

/**
 * Héroe editorial (landings, catálogo, páginas de confianza): titular grande alineado a la izquierda con máscara de
 * revelado, entradilla y, a la derecha, el arco de la campana o una banda de imagen a sangre. Nunca centrado.
 */
export function EditorialHero({
  label,
  title,
  intro,
  background = 'night',
  imageLayout = 'arch',
  image = null,
  media,
  primaryCta,
  secondaryCta,
  back,
  children,
  underHeader = true,
  id,
}: EditorialHeroProps) {
  const dark = isDark(background);
  const withArch = imageLayout === 'arch';
  return (
    <Section background={background} spacing="none" grain={dark} id={id} labelledBy="page-title">
      <div
        className={clsx(
          'page-grid items-end gap-y-10 pb-(--section-y-s)',
          underHeader
            ? 'pt-[calc(var(--header-h)+2.5rem)] lg:pt-[calc(var(--header-h)+4rem)]'
            : 'pt-(--section-y-s)',
        )}
      >
        <div
          className={clsx(
            withArch ? 'lg:col-span-7 lg:col-start-2' : 'lg:col-span-10 lg:col-start-2',
            'lg:row-start-1 lg:self-center',
          )}
        >
          {back && (
            <Reveal variant="fade" enter className="mb-6">
              <SmartLink
                href={back.href}
                className="link-draw inline-flex min-h-11 items-center gap-2 text-sm text-(--tone-muted) hover:text-(--tone-fg)"
              >
                <span aria-hidden="true">←</span> {back.label}
              </SmartLink>
            </Reveal>
          )}
          {label && (
            <Reveal variant="fade" enter>
              <p className="label text-(--tone-accent)">{label}</p>
            </Reveal>
          )}
          <RevealText
            as="h1"
            id="page-title"
            mode="enter"
            text={title}
            className={clsx('mt-5 font-display', withArch ? 'text-display-l' : 'text-display-xl')}
          />
          {intro && (
            <Reveal variant="slide" enter index={1}>
              <p className="measure mt-6 text-lead text-(--tone-muted)">{intro}</p>
            </Reveal>
          )}
          {children && (
            <Reveal variant="slide" enter index={2} className="mt-8">
              {children}
            </Reveal>
          )}
          {(primaryCta || secondaryCta) && (
            <Reveal
              variant="slide"
              enter
              index={3}
              className="mt-8 flex flex-wrap items-center gap-x-8 gap-y-4"
            >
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
        </div>

        {withArch && (
          <div className="order-first w-[min(64%,22rem)] lg:order-none lg:col-span-4 lg:col-start-9 lg:row-start-1 lg:w-full">
            {media ??
              (image ? (
                <Photo
                  image={image}
                  ratio="4/5"
                  arch
                  enter
                  preload
                  sizes="(min-width: 1024px) 32vw, 72vw"
                />
              ) : (
                <BrandFrame ratio="4/5" arch enter />
              ))}
          </div>
        )}
      </div>

      {imageLayout === 'band' && image && (
        <Photo image={image} ratio="21/9" enter preload sizes="100vw" className="w-full" />
      )}
    </Section>
  );
}
