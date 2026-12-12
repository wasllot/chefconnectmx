import { clsx } from 'clsx';
import Image, { type StaticImageData } from 'next/image';
import type { CSSProperties, ReactNode } from 'react';
import { canOptimizeRemoteImage } from '@/lib/remote-images';

/**
 * Referencia de imagen que reciben las secciones (y, mañana, los bloques del builder). `src` puede ser una importación
 * estática (fotos propias de `public/photos`, con ancho, alto y desenfoque automáticos) o una URL.
 */
export interface ImageRef {
  readonly src: StaticImageData | string;
  /** Texto alternativo. Cadena vacía = decorativa. */
  readonly alt: string;
  /** Punto focal (`object-position`), p. ej. `'45% 50%'`. */
  readonly position?: string;
}

export type FrameRatio = '4/5' | '3/2' | '2/3' | '1/1' | '21/9' | '3/4' | '16/9' | '5/4';

const RATIO: Record<FrameRatio, string> = {
  '4/5': 'aspect-[4/5]',
  '3/2': 'aspect-[3/2]',
  '2/3': 'aspect-[2/3]',
  '1/1': 'aspect-square',
  '21/9': 'aspect-[21/9]',
  '3/4': 'aspect-[3/4]',
  '16/9': 'aspect-video',
  '5/4': 'aspect-[5/4]',
};

/** URL absoluta o ruta servida por un Route Handler: no pasa por el optimizador (fotos de aliados en Storage/API). */
// Las descargas por el proxy (`/api/…`) y las fotos remotas que el optimizador no puede pedir se sirven tal cual.
const isUnoptimizable = (src: ImageRef['src']): boolean =>
  typeof src === 'string' &&
  (src.startsWith('/api/') || (/^https?:/.test(src) && !canOptimizeRemoteImage(src)));

/**
 * Foto dentro de un marco con `aspect-ratio` (CLS 0) y fondo `noche` mientras carga. Usa `next/image` (AVIF/WebP según
 * el navegador, `sizes` correcto); con importaciones estáticas añade el desenfoque de la propia foto como marcador.
 *
 * - `ratio`: proporción del marco. Sin `ratio`, el marco ocupa su contenedor (`fill`).
 * - `reveal`: máscara + escala al entrar en vista (capa de movimiento). `intro` la ejecuta al cargar (héroe).
 * - `zoom`: zoom 1 → 1.06 al pasar el cursor o con foco sobre el `.group` que la contiene.
 */
export function Photo({
  image,
  ratio,
  sizes,
  preload = false,
  reveal = false,
  intro = false,
  enter = false,
  zoom = false,
  arch = false,
  className,
  imgClassName,
  style,
  children,
}: {
  image: ImageRef;
  ratio?: FrameRatio;
  sizes: string;
  preload?: boolean;
  reveal?: boolean;
  intro?: boolean;
  /** Máscara + escala al cargar la página (arriba del pliegue). */
  enter?: boolean;
  zoom?: boolean;
  arch?: boolean;
  className?: string;
  imgClassName?: string;
  style?: CSSProperties;
  /** Capas encima de la foto (velos, texto). */
  children?: ReactNode;
}) {
  const isStatic = typeof image.src !== 'string';
  return (
    <div
      data-reveal={reveal && !intro && !enter ? 'image' : undefined}
      data-intro={intro ? 'image' : undefined}
      data-enter={enter && !intro ? 'image' : undefined}
      style={style}
      className={clsx(
        'relative overflow-hidden bg-night',
        ratio ? RATIO[ratio] : 'h-full w-full',
        arch && 'arch',
        className,
      )}
    >
      <div className={clsx('absolute inset-0', (reveal || intro || enter) && 'reveal-scale')}>
        <Image
          src={image.src}
          alt={image.alt}
          fill
          sizes={sizes}
          // Foto del LCP (arriba del pliegue): carga inmediata y prioridad alta. Con `preload` de next/image el navegador
          // la pedía con prioridad baja (Lighthouse: lcp-discovery-insight); React la precarga igual desde el <head>.
          {...(preload ? { loading: 'eager' as const, fetchPriority: 'high' as const } : {})}
          placeholder={isStatic ? 'blur' : 'empty'}
          unoptimized={isUnoptimizable(image.src)}
          className={clsx('object-cover', zoom && 'zoom-media', imgClassName)}
          style={image.position ? { objectPosition: image.position } : undefined}
        />
      </div>
      {children}
    </div>
  );
}
