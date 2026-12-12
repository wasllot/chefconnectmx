import { clsx } from 'clsx';
import Image from 'next/image';
import type { ReactNode } from 'react';
import type { FrameRatio } from './photo';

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

/**
 * Marco de marca para cuando aún no hay fotografía (02 §6.5, riesgo "pocas fotos"): penumbra cálida con brillo
 * dorado, grano y el pin de la marca como marca de agua. Puede llevar un monograma (iniciales del aliado) o un icono.
 * Es decorativo: el nombre siempre aparece como texto fuera del marco.
 */
export function BrandFrame({
  ratio,
  monogram,
  icon,
  arch = false,
  reveal = false,
  intro = false,
  enter = false,
  className,
  children,
}: {
  ratio?: FrameRatio;
  /** Iniciales grandes en tipografía de titulares. */
  monogram?: string;
  /** Icono de línea (lucide) en dorado. */
  icon?: ReactNode;
  arch?: boolean;
  reveal?: boolean;
  intro?: boolean;
  enter?: boolean;
  className?: string;
  children?: ReactNode;
}) {
  return (
    <div
      aria-hidden={children ? undefined : true}
      data-reveal={reveal && !intro && !enter ? 'image' : undefined}
      data-intro={intro ? 'image' : undefined}
      data-enter={enter && !intro ? 'image' : undefined}
      className={clsx(
        'grain relative overflow-hidden brand-texture text-brand-300',
        ratio ? RATIO[ratio] : 'h-full w-full',
        arch && 'arch',
        className,
      )}
    >
      <div className={clsx('absolute inset-0', (reveal || intro || enter) && 'reveal-scale')}>
        <Image
          src="/brand/pin.png"
          alt=""
          width={160}
          height={167}
          className="pointer-events-none absolute -right-[8%] -bottom-[6%] h-[46%] w-auto opacity-[0.12]"
        />
        <div className="absolute inset-0 flex items-center justify-center">
          {monogram ? (
            <span className="font-display text-[clamp(3.5rem,9vw,8rem)] font-light tracking-[-0.04em] text-brand-300/90">
              {monogram}
            </span>
          ) : icon ? (
            <span className="text-brand-400/90 [&_svg]:h-[clamp(3rem,6vw,5rem)] [&_svg]:w-auto">
              {icon}
            </span>
          ) : null}
        </div>
      </div>
      {children}
    </div>
  );
}

/** Iniciales (máximo dos) de un nombre. */
export function initialsOf(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]!.toUpperCase())
    .join('');
}
