import type { Locale } from '../shared/types';

export const ALLY_TYPES = ['chef', 'mixologist', 'sommelier'] as const;
export type AllyType = (typeof ALLY_TYPES)[number];

export const isAllyType = (value: unknown): value is AllyType =>
  typeof value === 'string' && (ALLY_TYPES as readonly string[]).includes(value);

/** Segmento de URL por idioma: /es/mixologo/ana-lopez y /en/mixologist/ana-lopez. */
const URL_SEGMENTS: Record<Locale, Record<AllyType, string>> = {
  es: { chef: 'chef', mixologist: 'mixologo', sommelier: 'sommelier' },
  en: { chef: 'chef', mixologist: 'mixologist', sommelier: 'sommelier' },
};

export const allyTypeUrlSegment = (type: AllyType, locale: Locale): string =>
  URL_SEGMENTS[locale][type];

/** Resuelve un segmento de URL (de cualquier idioma) al tipo de aliado. */
export function allyTypeFromUrlSegment(segment: string): AllyType | null {
  const normalized = segment.toLowerCase();
  for (const locale of Object.keys(URL_SEGMENTS) as Locale[]) {
    for (const type of ALLY_TYPES) {
      if (URL_SEGMENTS[locale][type] === normalized) return type;
    }
  }
  return null;
}

/** Categorías de platillos/bebidas; los mixólogos y sommeliers usan bebidas y vinos. */
export const DISH_CATEGORIES = ['starter', 'main', 'dessert', 'drink', 'wine'] as const;
export type DishCategory = (typeof DISH_CATEGORIES)[number];
