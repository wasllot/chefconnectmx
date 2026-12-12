import { fail, ok, type Result } from '../shared/result';
import type { Money } from '../shared/money';

/** Escalón de precio por persona según el número de invitados (RF-05). */
export interface PriceTier {
  readonly minGuests: number;
  readonly maxGuests: number;
  readonly pricePerPerson: Money;
}

/** Precio por persona vigente para `guests` invitados. */
export function pricePerPersonFor(tiers: readonly PriceTier[], guests: number): Result<Money> {
  const tier = tiers.find((t) => guests >= t.minGuests && guests <= t.maxGuests);
  return tier
    ? ok(tier.pricePerPerson)
    : fail('price_tier_not_found', 'No hay precio para ese número de invitados', { guests });
}
