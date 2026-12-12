import { clsx } from 'clsx';
import type { ReactNode } from 'react';
import type { RevealVariant } from '@/components/site/reveal';

/**
 * Variantes comunes de todas las secciones (controles del builder, docs/PLAN-PLATAFORMA-PREMIUM.md §5). Son finitas y
 * se traducen a clases ya compiladas: el builder nunca inyecta CSS libre.
 */
export const SECTION_BACKGROUNDS = ['night', 'charcoal', 'graphite', 'cream', 'bone'] as const;
export const SECTION_SPACINGS = ['none', 's', 'm', 'l'] as const;
export const SECTION_WIDTHS = ['text', 'wide', 'bleed'] as const;
/** Animación de entrada: `none` (ninguna), `appear` (aparecer) o `slide` (deslizar 24 px). */
export const SECTION_ANIMATIONS = ['none', 'appear', 'slide'] as const;

export type SectionBackground = (typeof SECTION_BACKGROUNDS)[number];
export type SectionSpacing = (typeof SECTION_SPACINGS)[number];
export type SectionWidth = (typeof SECTION_WIDTHS)[number];
export type SectionAnimation = (typeof SECTION_ANIMATIONS)[number];

export interface SectionStyle {
  /** Fondo. Oscuros: `night`, `charcoal`, `graphite`. Claros: `cream`, `bone`. */
  readonly background?: SectionBackground;
  /** Ritmo vertical: S 40–64 px · M 56–104 px · L 72–128 px (`clamp`). */
  readonly spacing?: SectionSpacing;
  /** Ancho del contenido: `text` (medida de lectura, cols. 2–8), `wide` (cols. 2–12) o `bleed` (a sangre). */
  readonly width?: SectionWidth;
  readonly animation?: SectionAnimation;
  /** Ancla (`#id`) de la sección. */
  readonly id?: string;
  /** Filete superior (útil entre crema y hueso, que casi no se distinguen). */
  readonly ruleTop?: boolean;
}

const BACKGROUND: Record<SectionBackground, string> = {
  night: 'bg-night tone-dark',
  charcoal: 'bg-charcoal tone-dark',
  graphite: 'bg-graphite tone-dark',
  cream: 'bg-cream tone-light',
  bone: 'bg-bone tone-light',
};

const SPACING: Record<SectionSpacing, string> = {
  none: '',
  s: 'section-s',
  m: 'section-m',
  l: 'section-l',
};

/** Columnas que ocupa el contenido principal según `width` (rejilla de 12 en escritorio). */
export const WIDTH_COLUMNS: Record<SectionWidth, string> = {
  text: 'lg:col-span-7 lg:col-start-2',
  wide: 'lg:col-span-11 lg:col-start-2',
  bleed: 'lg:col-span-12 lg:col-start-1',
};

export const isDark = (background: SectionBackground) =>
  background === 'night' || background === 'charcoal' || background === 'graphite';

/** Traduce la animación del builder a la variante de la capa de movimiento. */
export const revealOf = (animation: SectionAnimation = 'slide'): RevealVariant =>
  animation === 'none' ? 'none' : animation === 'appear' ? 'fade' : 'slide';

/**
 * Marco de sección: fondo (con su tono de texto), ritmo vertical y filete opcional. El contenido decide su rejilla
 * (`page-grid`) para poder sangrar imágenes.
 */
export function Section({
  background = 'cream',
  spacing = 'm',
  id,
  ruleTop = false,
  className,
  labelledBy,
  grain = false,
  children,
}: Omit<SectionStyle, 'width' | 'animation'> & {
  className?: string;
  labelledBy?: string;
  /** Grano de 6 % (solo fondos oscuros). */
  grain?: boolean;
  children: ReactNode;
}) {
  return (
    <section
      id={id}
      aria-labelledby={labelledBy}
      className={clsx(
        'relative',
        BACKGROUND[background],
        SPACING[spacing],
        ruleTop && 'border-t border-(--tone-line)',
        grain && isDark(background) && 'grain',
        className,
      )}
    >
      {children}
    </section>
  );
}
