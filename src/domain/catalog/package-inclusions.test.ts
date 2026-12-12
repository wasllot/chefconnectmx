import { describe, expect, it } from 'vitest';
import {
  inclusionsToMap,
  isPackageInclusionItem,
  normalizeInclusions,
  PACKAGE_INCLUSION_ITEMS,
  splitInclusions,
  standardInclusions,
} from './package-inclusions';

describe('«qué incluye / qué no» (P-01)', () => {
  it('la lista cerrada tiene los conceptos mínimos en el orden en que se muestran', () => {
    expect(PACKAGE_INCLUSION_ITEMS).toEqual([
      'groceries',
      'onsite_service',
      'kitchen_cleanup',
      'cooking_equipment',
      'tableware',
      'beverages',
      'serving_staff',
      'gratuity',
      'vat',
    ]);
    expect(isPackageInclusionItem('vat')).toBe(true);
    expect(isPackageInclusionItem('helicopter')).toBe(false);
  });

  it('el reparto estándar del chef deja aparte bebidas, vajilla, meseros, propina e IVA', () => {
    const chef = standardInclusions('chef');
    expect(
      Object.entries(chef)
        .filter(([, on]) => on)
        .map(([item]) => item),
    ).toEqual(['groceries', 'onsite_service', 'kitchen_cleanup', 'cooking_equipment']);
    expect(standardInclusions('mixologist').beverages).toBe(true);
    expect(standardInclusions('sommelier').tableware).toBe(true);
    expect(standardInclusions('sommelier').gratuity).toBe(false);
  });

  it('normaliza la lista de la API: orden fijo, desconocidos fuera y faltantes como no incluidos', () => {
    const list = normalizeInclusions([
      { item: 'vat', included: true },
      { item: 'helicopter', included: true },
      { item: 'groceries', included: true },
      { item: 'beverages', included: false },
    ]);
    expect(list.map((entry) => entry.item)).toEqual([...PACKAGE_INCLUSION_ITEMS]);
    expect(splitInclusions(list)).toEqual({
      included: ['groceries', 'vat'],
      excluded: [
        'onsite_service',
        'kitchen_cleanup',
        'cooking_equipment',
        'tableware',
        'beverages',
        'serving_staff',
        'gratuity',
      ],
    });
  });

  it('el mapa del editor ida y vuelta conserva cada valor', () => {
    const standard = standardInclusions('chef');
    const list = PACKAGE_INCLUSION_ITEMS.map((item) => ({ item, included: standard[item] }));
    expect(inclusionsToMap(list)).toEqual(standard);
  });
});
