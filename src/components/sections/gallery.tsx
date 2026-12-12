import { clsx } from 'clsx';
import { GalleryRail } from '@/components/site/gallery-rail';
import { Photo } from '@/components/site/photo';
import { Reveal } from '@/components/site/reveal';
import { Section, revealOf, type SectionStyle } from './section';
import { SectionHeading } from './section-heading';
import type { ImageRef } from './types';

export interface GalleryProps extends SectionStyle {
  readonly label?: string;
  readonly index?: string;
  readonly title?: string;
  /** Nombre accesible del riel ("Galería de fotos de Mariana Ortega"). */
  readonly railLabel: string;
  readonly images: readonly ImageRef[];
  /**
   * `rail`: riel con `scroll-snap` que sangra por la derecha (primera foto a doble ancho) y contador.
   * `mosaic`: composición de 12 columnas 7/5 · 4/4/4 · 5/7 con tres proporciones.
   */
  readonly layout?: 'rail' | 'mosaic';
}

const RAIL_RATIOS = ['aspect-[3/2]', 'aspect-[4/5]', 'aspect-square', 'aspect-[4/5]'] as const;
const MOSAIC = [
  'sm:col-span-5 lg:col-span-7 aspect-[3/2]',
  'sm:col-span-3 lg:col-span-5 aspect-[4/5] lg:aspect-[5/6]',
  'sm:col-span-4 lg:col-span-4 aspect-square',
  'sm:col-span-4 lg:col-span-4 aspect-[4/5]',
  'sm:col-span-8 lg:col-span-4 aspect-square',
  'sm:col-span-3 lg:col-span-5 aspect-[4/5] lg:aspect-[5/6]',
  'sm:col-span-5 lg:col-span-7 aspect-[3/2]',
] as const;

/** Galería (02 §6.6): fotos del aliado o de la marca; carga diferida salvo la primera. */
export function Gallery({
  label,
  index,
  title,
  railLabel,
  images,
  layout = 'rail',
  background = 'bone',
  spacing = 'm',
  animation = 'slide',
  id,
  ruleTop,
}: GalleryProps) {
  const reveal = revealOf(animation);
  if (images.length === 0) return null;

  return (
    <Section background={background} spacing={spacing} id={id} ruleTop={ruleTop}>
      {title && (
        <div className="page-grid mb-(--section-y-s)">
          <SectionHeading index={index} label={label} title={title} reveal={reveal} size="m" />
        </div>
      )}
      {layout === 'rail' ? (
        <Reveal variant={reveal === 'none' ? 'none' : 'fade'}>
          <GalleryRail label={railLabel}>
            {images.map((image, i) => (
              <div
                key={i}
                className={clsx(
                  'h-[min(58svh,32rem)]',
                  i === 0
                    ? 'aspect-[3/2] max-w-[86vw]'
                    : `${RAIL_RATIOS[i % RAIL_RATIOS.length]} max-w-[78vw]`,
                )}
              >
                <Photo image={image} sizes="(min-width: 1024px) 50vw, 86vw" />
              </div>
            ))}
          </GalleryRail>
        </Reveal>
      ) : (
        <div className="page-grid gap-y-(--grid-gap)">
          {images.map((image, i) => (
            <div key={i} className={clsx('group', MOSAIC[i % MOSAIC.length])}>
              <Photo
                image={image}
                reveal={reveal !== 'none'}
                zoom
                sizes="(min-width: 1024px) 50vw, 92vw"
              />
            </div>
          ))}
        </div>
      )}
    </Section>
  );
}
