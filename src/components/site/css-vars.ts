import type { CSSProperties } from 'react';

/** Variables CSS en línea (`--i`, `--p`…) con el tipo de `style`. */
export const cssVars = (vars: Record<`--${string}`, string | number>): CSSProperties =>
  vars as CSSProperties;
