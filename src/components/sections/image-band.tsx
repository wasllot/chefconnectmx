import { clsx } from 'clsx';
import { BrandFrame } from '@/components/site/brand-frame';
import { Photo } from '@/components/site/photo';
import { Reveal } from '@/components/site/reveal';
import { revealOf, type SectionAnimation } from './section';
import type { ImageRef } from './types';

export interface ImageBandProps {
  /** Foto a sangre. Sin foto: marco de marca. */
  readonly image: ImageRef | null;
  /** Texto sobre el velo (frase de marca o cita). Opcional. */
  readonly text?: string;
  /** Firma o etiqueta bajo el texto. */
  readonly caption?: string;
  /** Proporción: 21:9 (por defecto) o 16:9 (más alta en pantallas medianas). */
  readonly ratio?: '21/9' | '16/9';
  readonly animation?: SectionAnimation;
  readonly id?: string;
}

/**
 * Banda de imagen a sangre (02 §6.5): 21:9 con velo degradado de `rgba(10,10,10,0)` a `rgba(10,10,10,.72)` donde cae
 * el texto (≥ 0.72 bajo la columna de texto: contraste ≥ 4.5:1 con crema). Para texto encima, usa fotos oscuras. En móvil
 * sube a 4:5 para que la foto no quede como una tira.
 */
export function ImageBand({
  image,
  text,
  caption,
  ratio = '21/9',
  animation = 'slide',
  id,
}: ImageBandProps) {
  const reveal = revealOf(animation);
  const frameClass = clsx(
    'w-full aspect-[4/5] sm:aspect-[16/10]',
    ratio === '21/9' ? 'lg:aspect-[21/9]' : 'lg:aspect-video',
  );
  const overlay = (text || caption) && (
    <div className="tone-dark absolute inset-0 flex items-end bg-[linear-gradient(180deg,rgb(10_10_10/0)_30%,rgb(10_10_10/0.72)_78%)] lg:bg-[linear-gradient(90deg,rgb(10_10_10/0.82)_0%,rgb(10_10_10/0.72)_50%,rgb(10_10_10/0)_85%)] lg:items-center">
      <div className="page-grid w-full pb-10 lg:pb-0">
        <Reveal variant={reveal} className="lg:col-span-5 lg:col-start-2">
          {text && (
            <p className="font-display text-[clamp(1.5rem,1rem+1.8vw,2.75rem)] leading-[1.2] font-light text-cream">
              {text}
            </p>
          )}
          {caption && <p className="label mt-6 text-brand-300">{caption}</p>}
        </Reveal>
      </div>
    </div>
  );
  return (
    <section id={id} className="relative bg-night">
      {image ? (
        <Photo image={image} reveal={reveal !== 'none'} sizes="100vw" className={frameClass}>
          {overlay}
        </Photo>
      ) : (
        <BrandFrame reveal={reveal !== 'none'} className={frameClass}>
          {overlay}
        </BrandFrame>
      )}
    </section>
  );
}
