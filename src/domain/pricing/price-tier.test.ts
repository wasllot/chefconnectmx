import { describe, expect, it } from 'vitest';
import { Money } from '../shared/money';
import { unwrap } from '../shared/result';
import { pricePerPersonFor, type PriceTier } from './price-tier';

const tier = (minGuests: number, maxGuests: number, pesos: number): PriceTier => ({
  minGuests,
  maxGuests,
  pricePerPerson: Money.pesos(pesos),
});

const TIERS = [tier(2, 4, 1500), tier(5, 8, 1300), tier(9, 12, 1100)];

describe('pricePerPersonFor', () => {
  it.each([
    [2, 1500],
    [4, 1500],
    [5, 1300],
    [8, 1300],
    [9, 1100],
    [12, 1100],
  ])('para %i invitados cobra $%i por persona', (guests, expected) => {
    expect(unwrap(pricePerPersonFor(TIERS, guests)).equals(Money.pesos(expected))).toBe(true);
  });

  it('falla fuera de los escalones', () => {
    expect(pricePerPersonFor(TIERS, 1).ok).toBe(false);
    expect(pricePerPersonFor(TIERS, 13).ok).toBe(false);
  });
});
