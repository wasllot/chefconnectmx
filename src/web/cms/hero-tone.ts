import type { CmsBlockData } from '@/application/read-models/cms';
import { isBlockType, readBlockProps } from './blocks';

/**
 * Tono con el que abre una página del builder, para el encabezado del sitio: `dark` si el primer bloque es un héroe oscuro
 * (el encabezado empieza transparente encima, como en las páginas en código) y `light` en cualquier otro caso (sólido desde
 * el principio, para no dejar texto claro sobre fondo claro).
 *
 * Héroes oscuros: `Hero` (foto a sangre sobre noche) y `EditorialHero` con fondo `night` (el de omisión) o `charcoal`. Un
 * primer bloque que se oculta en algún ancho no cuenta: en ese ancho la página abriría con el siguiente.
 */
export type HeroTone = 'dark' | 'light';

export function heroTone(blocks: readonly CmsBlockData[]): HeroTone {
  const first = blocks[0];
  if (!first || !isBlockType(first.type)) return 'light';
  if (first.type === 'Hero') {
    const props = readBlockProps('Hero', first.props);
    return props && !props.hideMobile && !props.hideTablet ? 'dark' : 'light';
  }
  if (first.type === 'EditorialHero') {
    const props = readBlockProps('EditorialHero', first.props);
    if (!props || props.hideMobile || props.hideTablet) return 'light';
    return (props.background ?? 'night') === 'cream' ? 'light' : 'dark';
  }
  return 'light';
}
