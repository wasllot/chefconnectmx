import { clsx } from 'clsx';
import { Fragment, createElement, type CSSProperties, type ReactNode } from 'react';

/**
 * Capa de movimiento, parte declarativa (sin JavaScript propio: funciona en componentes de servidor y de cliente).
 *
 * Cada componente marca su elemento con `data-reveal`; `MotionRuntime` (un solo IntersectionObserver para toda la
 * página) le añade `is-in` cuando entra en vista y el CSS de `globals.css` hace el resto (solo transform, opacity y
 * clip-path). El estado inicial oculto solo existe con la clase `js-motion` en <html>: sin JS o con movimiento reducido
 * el contenido se ve desde el principio.
 */

/** Variante de entrada. `none` no anima; `fade` = aparecer; `slide` = subir 24 px y aparecer. */
export type RevealVariant = 'none' | 'fade' | 'slide';

type Tag =
  | 'div'
  | 'section'
  | 'header'
  | 'footer'
  | 'article'
  | 'aside'
  | 'figure'
  | 'li'
  | 'ul'
  | 'ol'
  | 'dl'
  | 'p'
  | 'span'
  | 'h1'
  | 'h2'
  | 'h3'
  | 'h4';

type VarStyle = CSSProperties & Record<`--${string}`, string | number>;

export function Reveal({
  as = 'div',
  variant = 'slide',
  index = 0,
  enter = false,
  className,
  style,
  id,
  children,
}: {
  as?: Tag;
  variant?: RevealVariant;
  /** Entrada al cargar la página (animación CSS, sin esperar a JS): para lo que está arriba del pliegue. */
  enter?: boolean;
  /** Posición en una cuadrícula: retrasa la entrada `index × 80 ms` (cascada). */
  index?: number;
  className?: string;
  style?: CSSProperties;
  id?: string;
  children?: ReactNode;
}) {
  const props: Record<string, unknown> = { className, id };
  if (variant !== 'none') {
    props[enter ? 'data-enter' : 'data-reveal'] = enter ? 'fade' : variant;
    props['style'] = { ...style, '--i': index } as VarStyle;
  } else if (style) {
    props['style'] = style;
  }
  return createElement(as, props, children);
}

/**
 * Titular que se revela palabra por palabra dentro de una máscara (efecto de "líneas"). No necesita medir el texto,
 * así funciona igual en cualquier ancho. `mode="scroll"` espera a entrar en vista; `mode="enter"` anima al cargar con
 * CSS (arriba del pliegue, sin esperar a JS); `mode="intro"` es la intro de marca del héroe (solo la primera visita).
 */
export function RevealText({
  text,
  as = 'h2',
  className,
  delayMs = 0,
  mode = 'scroll',
  animate = true,
  id,
}: {
  text: string;
  as?: Extract<Tag, 'h1' | 'h2' | 'h3' | 'h4' | 'p' | 'span' | 'div'>;
  className?: string;
  delayMs?: number;
  mode?: 'scroll' | 'intro' | 'enter';
  /** `false` pinta el texto sin máscaras (variante "ninguna" de los bloques). */
  animate?: boolean;
  id?: string;
}) {
  if (!animate) return createElement(as, { className, id }, text);
  const words = text.split(/\s+/).filter(Boolean);
  const props: Record<string, unknown> = {
    className,
    id,
    style: { '--d': `${delayMs}ms` } as VarStyle,
  };
  props[mode === 'intro' ? 'data-intro' : mode === 'enter' ? 'data-enter' : 'data-reveal'] = 'text';
  return createElement(
    as,
    props,
    words.map((word, index) => (
      <Fragment key={index}>
        <span className="reveal-mask">
          <span style={{ '--w': index } as VarStyle}>{word}</span>
        </span>
        {index < words.length - 1 ? ' ' : null}
      </Fragment>
    )),
  );
}

/** Declaración larga: las palabras "se encienden" en cascada al entrar en vista (02 §6.6, sección 2). */
export function RevealWords({
  text,
  as = 'p',
  className,
  animate = true,
}: {
  text: string;
  as?: Extract<Tag, 'p' | 'h2' | 'h3' | 'div'>;
  className?: string;
  animate?: boolean;
}) {
  if (!animate) return createElement(as, { className }, text);
  const words = text.split(/\s+/).filter(Boolean);
  return createElement(
    as,
    { className, 'data-reveal': 'words' },
    words.map((word, index) => (
      <Fragment key={index}>
        <span className="reveal-word" style={{ '--w': index } as VarStyle}>
          {word}
        </span>
        {index < words.length - 1 ? ' ' : null}
      </Fragment>
    )),
  );
}

/** Filete de 1 px que se dibuja de izquierda a derecha al entrar en vista. Decorativo. */
export function Rule({
  className,
  animate = true,
  index = 0,
  strong = false,
}: {
  className?: string;
  animate?: boolean;
  index?: number;
  strong?: boolean;
}) {
  return (
    <span
      aria-hidden="true"
      data-reveal={animate ? 'rule' : undefined}
      style={animate ? ({ '--i': index } as VarStyle) : undefined}
      className={clsx(
        'block h-px w-full',
        strong ? 'bg-(--tone-line-strong)' : 'bg-(--tone-line)',
        className,
      )}
    />
  );
}
