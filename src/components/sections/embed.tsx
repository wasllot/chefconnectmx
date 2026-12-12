import { clsx } from 'clsx';
import { Reveal } from '@/components/site/reveal';
import { Section, WIDTH_COLUMNS, revealOf, type SectionStyle } from './section';

export interface EmbedProps extends SectionStyle {
  /** URL ya validada contra la lista del contrato (YouTube sin cookies o Google Maps, por https). */
  readonly src: string;
  /** Nombre accesible del marco ("Video: así trabaja un chef privado", "Mapa de Sayulita"). */
  readonly title: string;
  readonly ratio?: '16/9' | '4/3' | '1/1';
  /** Pie bajo el marco. */
  readonly caption?: string;
}

const RATIO = { '16/9': 'aspect-video', '4/3': 'aspect-[4/3]', '1/1': 'aspect-square' } as const;

/**
 * Incrustar (builder, catálogo cerrado): un video de YouTube (dominio de privacidad mejorada) o un mapa de Google Maps en
 * un `iframe` con `sandbox`, carga diferida y sin enviar la URL completa como referente. Nunca HTML ni scripts libres: quien
 * lo use debe validar `src` contra `embedHosts` (`isEmbedAllowed`).
 */
export function Embed({
  src,
  title,
  ratio = '16/9',
  caption,
  background = 'cream',
  spacing = 'm',
  width = 'wide',
  animation = 'slide',
  id,
  ruleTop,
}: EmbedProps) {
  const reveal = revealOf(animation);
  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      <div className={clsx(width === 'bleed' ? '' : 'page-grid')}>
        <Reveal
          as="figure"
          variant={reveal === 'none' ? 'none' : 'fade'}
          className={width === 'bleed' ? 'w-full' : WIDTH_COLUMNS[width]}
        >
          <div className={clsx('relative w-full overflow-hidden bg-night', RATIO[ratio])}>
            <iframe
              src={src}
              title={title}
              loading="lazy"
              referrerPolicy="strict-origin-when-cross-origin"
              sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"
              allow="accelerometer; encrypted-media; fullscreen; gyroscope; picture-in-picture"
              allowFullScreen
              className="absolute inset-0 h-full w-full border-0"
            />
          </div>
          {caption && (
            <figcaption
              className={clsx('mt-3 text-sm text-(--tone-muted)', width === 'bleed' && 'page-wrap')}
            >
              {caption}
            </figcaption>
          )}
        </Reveal>
      </div>
    </Section>
  );
}
