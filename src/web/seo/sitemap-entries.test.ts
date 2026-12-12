import { describe, expect, it } from 'vitest';
import type { SeoIndexEntry } from '@/application/read-models/seo-admin';
import {
  builderEntries,
  codeEntries,
  entityIdFor,
  indexEntries,
  indexExclusions,
  mapLimited,
  mergeEntries,
  withoutExcluded,
} from './sitemap-entries';

const BASE = 'https://chefconnectmx.com';

const INDEX: SeoIndexEntry[] = [
  {
    entityType: 'ally',
    entityId: 'ally-1',
    slug: 'diego-salazar',
    allyType: 'mixologist',
    paths: { es: '/mixologo/diego-salazar', en: '/mixologist/diego-salazar' },
    sitemap: { es: true, en: true },
    updatedAt: new Date('2027-01-05T10:00:00.000Z'),
  },
  {
    entityType: 'zone',
    entityId: 'zone-1',
    slug: 'sayulita',
    allyType: null,
    paths: { es: '/zones/sayulita', en: '/zones/sayulita' },
    sitemap: { es: true, en: false },
    updatedAt: null,
  },
  {
    entityType: 'listing',
    entityId: 'allies',
    slug: 'allies',
    allyType: null,
    paths: { es: '/allies', en: '/allies' },
    sitemap: { es: false, en: false },
    updatedAt: null,
  },
];

describe('sitemap con el índice de entidades de la API', () => {
  it('una entrada por entidad e idioma, con las rutas de la API y la fecha real', () => {
    const entries = indexEntries(BASE, INDEX);
    expect(entries.map((e) => e.url)).toEqual([
      `${BASE}/es/mixologo/diego-salazar`,
      `${BASE}/en/mixologist/diego-salazar`,
      `${BASE}/es/zones/sayulita`,
      `${BASE}/en/zones/sayulita`,
      `${BASE}/es/allies`,
      `${BASE}/en/allies`,
    ]);
    expect(entries[0]).toEqual({
      url: `${BASE}/es/mixologo/diego-salazar`,
      lastModified: new Date('2027-01-05T10:00:00.000Z'),
      alternates: {
        languages: {
          es: `${BASE}/es/mixologo/diego-salazar`,
          en: `${BASE}/en/mixologist/diego-salazar`,
        },
      },
    });
    expect(entries[2]).not.toHaveProperty('lastModified');
  });

  it('quita lo marcado fuera del sitemap y lo saca del hreflang de su traducción', () => {
    const excluded = indexExclusions(BASE, INDEX);
    expect([...excluded]).toEqual([
      `${BASE}/en/zones/sayulita`,
      `${BASE}/es/allies`,
      `${BASE}/en/allies`,
    ]);
    const kept = withoutExcluded(indexEntries(BASE, INDEX), excluded);
    expect(kept.map((e) => e.url)).toEqual([
      `${BASE}/es/mixologo/diego-salazar`,
      `${BASE}/en/mixologist/diego-salazar`,
      `${BASE}/es/zones/sayulita`,
    ]);
    expect(kept[2]!.alternates.languages).toEqual({ es: `${BASE}/es/zones/sayulita` });
  });

  it('encuentra el id por slug (y por tipo o segmento de URL en aliados)', () => {
    expect(entityIdFor(INDEX, 'zone', 'sayulita')).toBe('zone-1');
    expect(entityIdFor(INDEX, 'ally', 'diego-salazar', 'mixologo')).toBe('ally-1');
    expect(entityIdFor(INDEX, 'ally', 'diego-salazar', 'mixologist')).toBe('ally-1');
    expect(entityIdFor(INDEX, 'ally', 'diego-salazar')).toBe('ally-1');
    expect(entityIdFor(INDEX, 'ally', 'diego-salazar', 'chef')).toBeUndefined();
    expect(entityIdFor(INDEX, 'zone', 'bucerias')).toBeUndefined();
  });
});

describe('sitemap', () => {
  it('páginas en código: una entrada por idioma con hreflang', () => {
    const entries = codeEntries(BASE, () => '/allies');
    expect(entries.map((e) => e.url)).toEqual([`${BASE}/es/allies`, `${BASE}/en/allies`]);
    expect(entries[0]!.alternates.languages).toEqual({
      es: `${BASE}/es/allies`,
      en: `${BASE}/en/allies`,
    });
    expect(codeEntries(BASE, () => '')[0]!.url).toBe(`${BASE}/es`);
  });

  it('páginas del builder con sus traducciones publicadas y fecha real', () => {
    const date = new Date('2027-01-10T18:00:00.000Z');
    const entries = builderEntries(BASE, [
      {
        locale: 'es',
        path: '/nosotros',
        alternates: [
          { locale: 'es', path: '/nosotros' },
          { locale: 'en', path: '/about' },
        ],
        updatedAt: date,
      },
      { locale: 'es', path: '/', alternates: [], updatedAt: null },
    ]);
    expect(entries[0]).toEqual({
      url: `${BASE}/es/nosotros`,
      lastModified: date,
      alternates: { languages: { es: `${BASE}/es/nosotros`, en: `${BASE}/en/about` } },
    });
    expect(entries[1]).toEqual({
      url: `${BASE}/es`,
      alternates: { languages: { es: `${BASE}/es` } },
    });
  });

  it('sin URL repetidas: gana la primera lista', () => {
    const builder = builderEntries(BASE, [
      { locale: 'es', path: '/', alternates: [], updatedAt: new Date('2027-01-01') },
    ]);
    const merged = mergeEntries(
      builder,
      codeEntries(BASE, () => ''),
    );
    expect(merged.map((e) => e.url)).toEqual([`${BASE}/es`, `${BASE}/en`]);
    expect(merged[0]!.lastModified).toEqual(new Date('2027-01-01'));
  });

  it('quita las URL fuera del sitemap y sus alternativas', () => {
    const entries = codeEntries(BASE, () => '/zones/sayulita');
    const kept = withoutExcluded(entries, new Set([`${BASE}/en/zones/sayulita`]));
    expect(kept).toHaveLength(1);
    expect(kept[0]!.alternates.languages).toEqual({ es: `${BASE}/es/zones/sayulita` });
  });

  it('mapLimited respeta el límite y el orden', async () => {
    let running = 0;
    let peak = 0;
    const results = await mapLimited([1, 2, 3, 4, 5, 6], 2, async (n) => {
      running++;
      peak = Math.max(peak, running);
      await new Promise((resolve) => setTimeout(resolve, 5));
      running--;
      return n * 10;
    });
    expect(results).toEqual([10, 20, 30, 40, 50, 60]);
    expect(peak).toBe(2);
  });
});
