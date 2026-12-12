'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useId, useMemo, useState } from 'react';
import { pricePerPersonFor } from '@/domain/pricing/price-tier';
import { Money } from '@/domain/shared/money';
import type { Locale } from '@/domain/shared/types';
import { formatMoney } from '@/web/format';

/**
 * Total estimado para N invitados (P-01) con los escalones publicados del paquete y la misma regla del dominio que usa
 * la reserva (`pricePerPersonFor`, centavos enteros). Es informativo: el total definitivo lo calcula el servidor al
 * enviar la solicitud, y no se cobra nada hasta que el aliado acepta.
 */
export function PriceEstimator({
  tiers,
  minGuests,
  maxGuests,
  initialGuests,
}: {
  /** Escalones en centavos (objetos planos: pasan del servidor al navegador). */
  tiers: ReadonlyArray<{ readonly min: number; readonly max: number; readonly cents: number }>;
  minGuests: number;
  maxGuests: number;
  /** Invitados con los que abre (p. ej. los del filtro del catálogo); se ajusta al rango del paquete. */
  initialGuests?: number;
}) {
  const t = useTranslations('profile.estimator');
  const locale = useLocale() as Locale;
  const id = useId();
  const [guests, setGuests] = useState(
    Math.min(maxGuests, Math.max(minGuests, initialGuests ?? 2)),
  );

  const quote = useMemo(() => {
    const price = pricePerPersonFor(
      tiers.map((tier) => ({
        minGuests: tier.min,
        maxGuests: tier.max,
        pricePerPerson: Money.fromCents(tier.cents),
      })),
      guests,
    );
    return price.ok ? { perPerson: price.value, total: price.value.times(guests) } : null;
  }, [tiers, guests]);

  const set = (value: number) => setGuests(Math.min(maxGuests, Math.max(minGuests, value)));
  const button =
    'inline-flex h-11 w-11 items-center justify-center rounded-full border border-(--tone-line-strong) text-lg transition-colors duration-200 enabled:hover:border-brand-700 disabled:opacity-35';

  return (
    <div className="border border-(--tone-line) bg-white/60 p-5 sm:p-6">
      <p className="label text-(--tone-accent)">{t('title')}</p>
      <div className="mt-4 flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-3">
          <label htmlFor={`${id}-guests`} className="text-sm font-semibold">
            {t('guests')}
          </label>
          <button
            type="button"
            className={button}
            onClick={() => set(guests - 1)}
            disabled={guests <= minGuests}
            aria-label={t('decrease')}
          >
            −
          </button>
          <input
            id={`${id}-guests`}
            type="number"
            inputMode="numeric"
            min={minGuests}
            max={maxGuests}
            value={guests}
            onChange={(event) => set(Number(event.target.value) || minGuests)}
            className="tabular h-11 w-16 rounded-md border border-ink/20 bg-white text-center font-semibold"
          />
          <button
            type="button"
            className={button}
            onClick={() => set(guests + 1)}
            disabled={guests >= maxGuests}
            aria-label={t('increase')}
          >
            +
          </button>
        </div>
        {quote && (
          <p className="tabular text-sm text-(--tone-muted)">
            {t('perPerson', { price: formatMoney(quote.perPerson, locale) })}
          </p>
        )}
      </div>
      <div className="mt-5 flex flex-wrap items-baseline justify-between gap-2 border-t border-(--tone-line) pt-4">
        <p className="text-sm" id={`${id}-total-label`}>
          {t('total', { count: guests })}
        </p>
        <p
          className="tabular font-display text-display-m font-light"
          aria-live="polite"
          aria-describedby={`${id}-total-label`}
        >
          {quote ? t('totalValue', { price: formatMoney(quote.total, locale) }) : '—'}
        </p>
      </div>
      <p className="mt-3 text-xs text-(--tone-muted)">{t('note')}</p>
    </div>
  );
}
