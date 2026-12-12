import { describe, expect, it } from 'vitest';
import { heroTone } from './hero-tone';

const block = (type: string, props: Record<string, unknown> = {}) => ({
  type,
  props: { id: `${type}-1`, ...props },
});

describe('tono con el que abre una página del builder (encabezado transparente)', () => {
  it('es oscuro si abre con el héroe de foto', () => {
    expect(heroTone([block('Hero', { title: 'Hola' }), block('RichText')])).toBe('dark');
  });

  it('es oscuro con el héroe editorial en noche (el de omisión) o carbón, y claro en crema', () => {
    expect(heroTone([block('EditorialHero', { title: 'Nosotros' })])).toBe('dark');
    expect(heroTone([block('EditorialHero', { background: 'night' })])).toBe('dark');
    expect(heroTone([block('EditorialHero', { background: 'charcoal' })])).toBe('dark');
    expect(heroTone([block('EditorialHero', { background: 'cream' })])).toBe('light');
  });

  it('es claro si la página no abre con un héroe, está vacía o el primer bloque no es del catálogo', () => {
    expect(heroTone([])).toBe('light');
    expect(heroTone([block('RichText', { background: 'night' }), block('Hero')])).toBe('light');
    expect(heroTone([block('Desconocido')])).toBe('light');
  });

  it('no cuenta un héroe que se oculta en móvil o en tableta', () => {
    expect(heroTone([block('Hero', { hideMobile: true })])).toBe('light');
    expect(heroTone([block('EditorialHero', { hideTablet: true })])).toBe('light');
  });

  it('un fondo fuera de la lista se descarta y queda el de omisión (noche)', () => {
    expect(heroTone([block('EditorialHero', { background: 'neon' })])).toBe('dark');
  });
});
