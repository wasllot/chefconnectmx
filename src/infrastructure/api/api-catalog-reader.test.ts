import { describe, expect, it } from 'vitest';
import { standardInclusions } from '@/domain/catalog/package-inclusions';
import { Money } from '@/domain/shared/money';
import type { UserId } from '@/domain/shared/types';
import { FakeApi, fakeToken, okData } from '../../../tests/support/fake-api';
import { ApiCatalogReader } from './api-catalog-reader';
import { ApiClient } from './api-client';
import { ApiStudioReader } from './api-studio-reader';
import { createApiUseCases } from './api-use-cases';
import { BookingFolioIndex } from './booking-refs';
import { reviveStudioView } from './revive';

/** Oferta y confianza (F5: P-01 y P-02) tal como llegan de la API simulada. */

const clientFor = (api: FakeApi) =>
  new ApiClient({
    baseUrl: 'http://api.test',
    tokenProvider: fakeToken('tok-1'),
    fetch: api.fetch,
  });

const card = {
  id: 'a1',
  slug: 'mariana-ortega',
  type: 'chef',
  displayName: 'Mariana',
  headline: { es: 'h', en: 'h' },
  avatarPath: null,
  zones: [],
  cuisines: [],
  rating: null,
  priceRange: { from: 65000, to: 240000 },
  guestEstimate: null,
};

const inclusions = [
  { item: 'groceries', included: true },
  { item: 'onsite_service', included: true },
  { item: 'kitchen_cleanup', included: true },
  { item: 'cooking_equipment', included: true },
  { item: 'tableware', included: false },
  { item: 'beverages', included: false },
  { item: 'serving_staff', included: false },
  { item: 'gratuity', included: false },
  { item: 'vat', included: false },
];

const profile = {
  ...card,
  bio: { es: 'b', en: 'b' },
  experienceYears: 12,
  languages: [],
  galleryPaths: [],
  packages: [
    {
      id: 'p1',
      name: { es: 'VIP', en: 'VIP' },
      description: { es: '', en: '' },
      pairing: null,
      includedEquipment: null,
      durationMinutes: 180,
      minGuests: 2,
      maxGuests: 10,
      photoPath: 'u1/package-1.jpg',
      courses: [],
      tiers: [{ minGuests: 2, maxGuests: 10, pricePerPerson: 165000 }],
      inclusions,
      inclusionsNote: { es: 'Vajilla para 8', en: 'Tableware for 8' },
    },
  ],
  reviews: [],
  verification: {
    reviewedAt: '2026-11-20T17:05:00.250Z',
    checks: ['identity', 'address', 'tax_ids', 'experience', 'payout_account'],
  },
};

describe('ApiCatalogReader · oferta y confianza', () => {
  it('con invitados, la tarjeta trae el total estimado como Money (centavos enteros)', async () => {
    const api = new FakeApi().on(
      'GET /catalog/allies',
      okData([{ ...card, guestEstimate: { guests: 6, from: 450000, to: 1260000 } }]),
    );

    const [mariana] = await new ApiCatalogReader(clientFor(api)).search({ guests: 6 });

    expect(api.calls[0]?.query.get('guests')).toBe('6');
    expect(mariana?.guestEstimate).toEqual({
      guests: 6,
      from: Money.fromCents(450000),
      to: Money.fromCents(1260000),
    });
  });

  it('un total en pesos con decimales rompe el contrato (nunca se redondea en silencio)', async () => {
    const api = new FakeApi().on(
      'GET /catalog/allies',
      okData([{ ...card, guestEstimate: { guests: 6, from: 4500.5, to: 12600 } }]),
    );

    await expect(new ApiCatalogReader(clientFor(api)).search({ guests: 6 })).rejects.toThrow(
      /guestEstimate.from/,
    );
  });

  it('el perfil trae qué incluye cada paquete, su nota y qué se verificó con su fecha', async () => {
    const api = new FakeApi().on('GET /catalog/allies/chef/mariana-ortega', okData(profile));

    const result = await new ApiCatalogReader(clientFor(api)).getProfile('chef', 'mariana-ortega');

    const pkg = result?.packages[0];
    expect(pkg?.inclusions.filter((i) => i.included).map((i) => i.item)).toEqual([
      'groceries',
      'onsite_service',
      'kitchen_cleanup',
      'cooking_equipment',
    ]);
    expect(pkg?.inclusionsNote).toEqual({ es: 'Vajilla para 8', en: 'Tableware for 8' });
    expect(pkg?.photoPath).toBe('u1/package-1.jpg');
    expect(result?.guestEstimate).toBeNull();
    expect(result?.verification).toEqual({
      reviewedAt: new Date('2026-11-20T17:05:00.250Z'),
      checks: ['identity', 'address', 'tax_ids', 'experience', 'payout_account'],
    });
  });

  it('una API anterior sin estos campos no rompe el perfil: nada incluido, sin nota ni verificación', async () => {
    const { verification: _v, ...withoutVerification } = profile;
    const legacy = {
      ...withoutVerification,
      packages: profile.packages.map(({ inclusions: _i, inclusionsNote: _n, ...rest }) => rest),
    };
    const api = new FakeApi().on('GET /catalog/allies/chef/mariana-ortega', okData(legacy));

    const result = await new ApiCatalogReader(clientFor(api)).getProfile('chef', 'mariana-ortega');

    expect(result?.packages[0]?.inclusions.every((i) => !i.included)).toBe(true);
    expect(result?.packages[0]?.inclusions).toHaveLength(9);
    expect(result?.packages[0]?.inclusionsNote).toBeNull();
    expect(result?.verification).toEqual({ reviewedAt: null, checks: [] });
  });

  it('una fecha de revisión ilegible rompe el contrato', async () => {
    const api = new FakeApi().on(
      'GET /catalog/allies/chef/mariana-ortega',
      okData({ ...profile, verification: { reviewedAt: 'ayer', checks: [] } }),
    );

    await expect(
      new ApiCatalogReader(clientFor(api)).getProfile('chef', 'mariana-ortega'),
    ).rejects.toThrow(/verification.reviewedAt/);
  });
});

describe('panel del aliado · qué incluye', () => {
  it('el estudio trae las inclusiones completas y la nota de cada paquete', async () => {
    const api = new FakeApi().on(
      'GET /ally/studio',
      okData({
        studio: {
          publishedAt: null,
          guidelines: [],
          packages: [
            {
              id: 'p1',
              tiers: [],
              inclusions: [{ item: 'beverages', included: true }],
              inclusionsNote: { es: 'Hielo incluido', en: '' },
            },
          ],
        },
        readiness: null,
      }),
    );

    const view = await new ApiStudioReader(clientFor(api)).getByUserId('u1' as never);

    expect(view?.packages[0]?.inclusions).toHaveLength(9);
    expect(view?.packages[0]?.inclusions.find((i) => i.item === 'beverages')?.included).toBe(true);
    expect(view?.packages[0]?.inclusionsNote).toEqual({ es: 'Hielo incluido', en: '' });
  });

  it('un paquete del estudio sin inclusiones (API anterior) se lee sin nada incluido y nota vacía', () => {
    const view = reviveStudioView({
      publishedAt: null,
      guidelines: [],
      packages: [{ id: 'p1', tiers: [] }],
    } as never);
    expect(view.packages[0]?.inclusions.some((i) => i.included)).toBe(false);
    expect(view.packages[0]?.inclusionsNote).toEqual({ es: '', en: '' });
  });
});

describe('guardar un paquete · qué incluye', () => {
  it('PUT /ally/packages manda las inclusiones (mapa completo) y la nota; sin ellas no manda las claves', async () => {
    const api = new FakeApi().on('PUT /ally/packages', okData({ packageId: 'p-9' }));
    const useCases = createApiUseCases(clientFor(api), new BookingFolioIndex());
    const base = {
      actor: { userId: 'u-1' as UserId, role: 'ally' as const },
      sourceLocale: 'es' as const,
      packageId: null,
      name: { es: 'VIP', en: '' },
      description: { es: '', en: '' },
      pairing: { es: '', en: '' },
      includedEquipment: { es: '', en: '' },
      durationMinutes: 180,
      minGuests: 2,
      maxGuests: 10,
      courses: [],
      tiers: [{ minGuests: 2, maxGuests: 10, priceCents: 125000 }],
    };
    const inclusions = { ...standardInclusions('chef'), tableware: true };

    await useCases.savePackage.execute({
      ...base,
      inclusions,
      inclusionsNote: { es: 'Vajilla para 8', en: '' },
    });
    await useCases.savePackage.execute(base);

    const [withInclusions, legacy] = api
      .callsTo('PUT /ally/packages')
      .map((call) => call.json as Record<string, unknown>);
    expect(withInclusions?.['inclusions']).toEqual(inclusions);
    expect(withInclusions?.['inclusionsNote']).toEqual({ es: 'Vajilla para 8', en: '' });
    expect(legacy).not.toHaveProperty('inclusions');
    expect(legacy).not.toHaveProperty('inclusionsNote');
  });
});
