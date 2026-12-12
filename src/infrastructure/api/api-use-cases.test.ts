import { describe, expect, it } from 'vitest';
import type { WebUseCases } from '@/application/use-cases';
import { Money } from '@/domain/shared/money';
import { asId, type AllyId, type BookingId, type UserId } from '@/domain/shared/types';
import {
  aBookingView,
  errorBody,
  FakeApi,
  fakeToken,
  okData,
  toBookingViewDto,
} from '../../../tests/support/fake-api';
import { ApiClient } from './api-client';
import { BookingFolioIndex } from './booking-refs';
import { createApiUseCases } from './api-use-cases';

const actor = { userId: asId<'UserId'>('u1') as UserId, role: 'diner' as const };
const view = aBookingView();
const bookingId = view.booking.id as BookingId;
const folio = view.booking.props.folio;

function setup(api: FakeApi, options: { knownFolio?: boolean } = {}) {
  const index = new BookingFolioIndex();
  // Por omisión, la reserva ya se leyó (como hace la pantalla que muestra el botón).
  if (options.knownFolio !== false) index.remember(bookingId, folio);
  const client = new ApiClient({
    baseUrl: 'http://api.test',
    tokenProvider: fakeToken('tok-1'),
    fetch: api.fetch,
  });
  const useCases: WebUseCases = createApiUseCases(client, index);
  return { useCases, index };
}

const file = (name: string) => ({
  fileName: name,
  contentType: 'image/jpeg',
  data: new Uint8Array([0xff, 0xd8, 0xff, 0xe0, 1, 2, 3]),
});

describe('casos de uso de reservas sobre HTTP', () => {
  it('submitBookingRequest manda la solicitud sin dinerId y devuelve { bookingId, folio }', async () => {
    const api = new FakeApi().on(
      'POST /bookings',
      okData({ bookingId: 'b-1', folio: 'CCMX-ABC12345' }, 201),
    );
    const { useCases } = setup(api);

    const result = await useCases.submitBookingRequest.execute({
      dinerId: actor.userId,
      allyId: 'a1' as AllyId,
      packageId: 'p1' as never,
      zoneId: 'z1' as never,
      startsAt: new Date('2027-02-01T20:00:00.000Z'),
      address: 'Calle Mar 12',
      guests: 4,
      selections: [{ courseId: 'c1' as never, dishId: 'd1' as never }],
      dietaryRestrictions: null,
      hasHealthRestrictions: false,
      healthConsent: false,
      notes: null,
      invoice: null,
      acceptedTerms: true,
      allergens: ['peanut'],
      allergySeverity: 'severe',
    });

    expect(result).toEqual({ ok: true, value: { bookingId: 'b-1', folio: 'CCMX-ABC12345' } });
    const body = api.calls[0]?.json as Record<string, unknown>;
    expect(body['startsAt']).toBe('2027-02-01T20:00:00.000Z');
    expect(body['allyId']).toBe('a1');
    expect(body['selections']).toEqual([{ courseId: 'c1', dishId: 'd1' }]);
    expect(body['allergens']).toEqual(['peanut']);
    expect(body['allergySeverity']).toBe('severe');
    expect(body).not.toHaveProperty('dinerId');
    expect(body).not.toHaveProperty('actor');
    expect(api.calls[0]?.headers.get('Authorization')).toBe('Bearer tok-1');
  });

  it('un error de negocio de la API vuelve como Result con su código y detalles', async () => {
    const api = new FakeApi().on(
      'POST /bookings',
      errorBody(422, 'lead_time_too_short', 'Muy pronto', { minHours: 48 }),
    );
    const result = await setup(api).useCases.submitBookingRequest.execute({
      dinerId: actor.userId,
      allyId: 'a1' as AllyId,
      packageId: 'p1' as never,
      zoneId: 'z1' as never,
      startsAt: new Date(),
      address: 'x',
      guests: 1,
      selections: [],
      dietaryRestrictions: null,
      hasHealthRestrictions: false,
      healthConsent: false,
      notes: null,
      invoice: null,
      acceptedTerms: true,
      allergens: [],
      allergySeverity: 'none',
    });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('lead_time_too_short');
    expect(result.error.details).toEqual({ minHours: 48 });
  });

  it('acceptBookingRequest usa el folio de la reserva (ya leída) y no consulta listados', async () => {
    const api = new FakeApi().on(`POST /bookings/${folio}/accept`, okData(null));
    const result = await setup(api).useCases.acceptBookingRequest.execute({ bookingId, actor });
    expect(result).toEqual({ ok: true, value: undefined });
    expect(api.calls).toHaveLength(1);
    expect(api.calls[0]?.json).toEqual({ allergiesConfirmed: false });
  });

  it('acceptBookingRequest manda la confirmación expresa de las alergias', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${folio}/accept`,
      errorBody(422, 'allergies_not_confirmed', 'Confirma', { allergens: ['peanut'] }),
    );
    const failed = await setup(api).useCases.acceptBookingRequest.execute({ bookingId, actor });
    if (failed.ok) throw new Error('debía fallar');
    expect(failed.error.code).toBe('allergies_not_confirmed');

    const ok = new FakeApi().on(`POST /bookings/${folio}/accept`, okData(null));
    await setup(ok).useCases.acceptBookingRequest.execute({
      bookingId,
      actor,
      allergiesConfirmed: true,
    });
    expect(ok.calls[0]?.json).toEqual({ allergiesConfirmed: true });
  });

  it('si no conoce el folio lo busca en GET /bookings antes de aceptar', async () => {
    const api = new FakeApi()
      .on('GET /bookings', okData([toBookingViewDto(view)]))
      .on(`POST /bookings/${folio}/accept`, okData(null));
    const result = await setup(api, { knownFolio: false }).useCases.acceptBookingRequest.execute({
      bookingId,
      actor,
    });
    expect(result.ok).toBe(true);
    expect(api.calls.map((c) => `${c.method} ${c.path}`)).toEqual([
      'GET /bookings',
      `POST /bookings/${folio}/accept`,
    ]);
  });

  it('el administrador (GET /bookings le dice 403) encuentra el folio en GET /admin/bookings', async () => {
    const api = new FakeApi()
      .on('GET /bookings', errorBody(403, 'forbidden'))
      .on('GET /admin/bookings', okData([toBookingViewDto(view)]))
      .on(
        `POST /bookings/${folio}/cancel`,
        okData({ outcome: { kind: 'no_charge' }, status: 'cancelled' }),
      );
    const result = await setup(api, { knownFolio: false }).useCases.cancelBooking.execute({
      bookingId,
      actor: { ...actor, role: 'admin' },
      reason: 'standard',
      onBehalfOf: 'diner',
    });
    expect(result.ok).toBe(true);
    expect(api.callsTo('GET /admin/bookings')[0]?.query.get('limit')).toBe('500');
  });

  it('una reserva que no encuentra en ningún listado es not_found y no llama a la acción', async () => {
    const api = new FakeApi()
      .on('GET /bookings', okData([]))
      .on('GET /admin/bookings', errorBody(403, 'forbidden'));
    const result = await setup(api, { knownFolio: false }).useCases.acceptBookingRequest.execute({
      bookingId,
      actor,
    });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('not_found');
    expect(api.calls.some((c) => c.method === 'POST')).toBe(false);
  });

  it('rejectBookingRequest manda el motivo (o null)', async () => {
    const api = new FakeApi().on(`POST /bookings/${folio}/reject`, okData(null));
    const { useCases } = setup(api);
    await useCases.rejectBookingRequest.execute({ bookingId, actor });
    await useCases.rejectBookingRequest.execute({ bookingId, actor, reason: 'No tengo fecha' });
    expect(api.calls.map((c) => c.json)).toEqual([{ reason: null }, { reason: 'No tengo fecha' }]);
  });

  it('cancelBooking reconstruye el resultado con Money y no manda actor ni bookingId', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${folio}/cancel`,
      okData({
        outcome: {
          kind: 'refund',
          party: 'diner',
          tier: 'partial',
          refund: 250000,
          retained: 250000,
          commission: 45000,
          allyPayout: 205000,
          allyCharge: 0,
          gatewayFeeBearer: 'diner',
          offerAlternativeAlly: false,
        },
        status: 'cancelled',
      }),
    );
    const result = await setup(api).useCases.cancelBooking.execute({
      bookingId,
      actor,
      reason: 'standard',
    });
    if (!result.ok) throw new Error('debía salir bien');
    expect(result.value.status).toBe('cancelled');
    if (result.value.outcome.kind !== 'refund') throw new Error('debía ser reembolso');
    expect(result.value.outcome.refund).toEqual(Money.fromCents(250000));
    expect(result.value.outcome.allyPayout).toEqual(Money.fromCents(205000));
    expect(api.calls[0]?.json).toEqual({ reason: 'standard' });
  });

  it('rescheduleBooking manda la nueva fecha en ISO', async () => {
    const api = new FakeApi().on(`POST /bookings/${folio}/reschedule`, okData(null));
    await setup(api).useCases.rescheduleBooking.execute({
      bookingId,
      actor,
      newStartsAt: new Date('2027-03-01T20:00:00.000Z'),
    });
    expect(api.calls[0]?.json).toEqual({ newStartsAt: '2027-03-01T20:00:00.000Z' });
  });

  it('submitReview y openClaim usan el folio y mandan su cuerpo', async () => {
    const api = new FakeApi()
      .on(`POST /bookings/${folio}/review`, okData(null))
      .on(`POST /bookings/${folio}/claims`, okData({ claimId: 'cl-1' }, 201));
    const { useCases } = setup(api);

    expect(
      (await useCases.submitReview.execute({ bookingId, actor, rating: 5, comment: 'Excelente' }))
        .ok,
    ).toBe(true);
    const claim = await useCases.openClaim.execute({
      bookingId,
      actor,
      type: 'noncompliance',
      description: 'No llegó a tiempo',
    });
    expect(claim).toEqual({ ok: true, value: { claimId: 'cl-1' } });
    expect(api.callsTo(`POST /bookings/${folio}/review`)[0]?.json).toEqual({
      rating: 5,
      comment: 'Excelente',
    });
    expect(api.callsTo(`POST /bookings/${folio}/claims`)[0]?.json).toEqual({
      type: 'noncompliance',
      description: 'No llegó a tiempo',
    });
  });

  it('un 429 (demasiadas peticiones) vuelve como Result, no como excepción', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${folio}/review`,
      errorBody(429, 'too_many_requests'),
    );
    const result = await setup(api).useCases.submitReview.execute({
      bookingId,
      actor,
      rating: 5,
      comment: null,
    });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('invariant_violation');
    expect(result.error.details).toMatchObject({ apiCode: 'too_many_requests' });
  });

  it('un 401 por token vencido vuelve como forbidden', async () => {
    const api = new FakeApi().on(
      `POST /bookings/${folio}/accept`,
      errorBody(401, 'unauthenticated'),
    );
    const result = await setup(api).useCases.acceptBookingRequest.execute({ bookingId, actor });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('forbidden');
  });

  it('un 500 se propaga como excepción técnica', async () => {
    const api = new FakeApi().on(`POST /bookings/${folio}/accept`, errorBody(500, 'server_error'));
    await expect(
      setup(api).useCases.acceptBookingRequest.execute({ bookingId, actor }),
    ).rejects.toThrow(/500/);
  });
});

describe('casos de uso de administración sobre HTTP', () => {
  const admin = { userId: actor.userId, role: 'admin' as const };

  it('createManualRefund manda el monto en centavos y devuelve { refundId }', async () => {
    const api = new FakeApi().on('POST /admin/refunds', okData({ refundId: 'rf-1' }, 201));
    const result = await setup(api).useCases.createManualRefund.execute({
      bookingId,
      paymentId: 'pay-1',
      amount: Money.pesos(5000),
      reason: 'Pago con anomalía',
      actor: admin,
    });
    expect(result).toEqual({ ok: true, value: { refundId: 'rf-1' } });
    expect(api.calls[0]?.json).toEqual({
      bookingId,
      paymentId: 'pay-1',
      amount: 500000,
      reason: 'Pago con anomalía',
    });
  });

  it('registerPayout reconstruye bruto, descuentos y neto como Money', async () => {
    const api = new FakeApi().on(
      'POST /admin/payouts',
      okData({ payoutId: 'po-1', gross: 410000, deductions: 4060, net: 405940 }),
    );
    const result = await setup(api).useCases.registerPayout.execute({
      allyId: 'a1' as AllyId,
      bookingIds: [bookingId],
      transferReference: 'SPEI-123',
      actor: admin,
    });
    if (!result.ok) throw new Error('debía salir bien');
    expect(result.value.net).toEqual(Money.fromCents(405940));
    expect(result.value.deductions.cents).toBe(4060);
    expect(api.calls[0]?.json).toEqual({
      allyId: 'a1',
      bookingIds: [bookingId],
      transferReference: 'SPEI-123',
    });
  });

  it('executeRefund, resolveClaim y moderateReview llaman a su endpoint con el id', async () => {
    const api = new FakeApi()
      .on('POST /admin/refunds/rf-1/execute', okData(null))
      .on('POST /admin/claims/cl-1/resolve', okData(null))
      .on('POST /admin/reviews/rv-1/moderate', okData(null));
    const { useCases } = setup(api);
    expect((await useCases.executeRefund.execute({ refundId: 'rf-1', actor: admin })).ok).toBe(
      true,
    );
    expect(
      (await useCases.resolveClaim.execute({ claimId: 'cl-1', actor: admin, resolution: 'Listo' }))
        .ok,
    ).toBe(true);
    expect(
      (await useCases.moderateReview.execute({ reviewId: 'rv-1', visible: false, actor: admin }))
        .ok,
    ).toBe(true);
    expect(api.callsTo('POST /admin/claims/cl-1/resolve')[0]?.json).toEqual({
      resolution: 'Listo',
    });
    expect(api.callsTo('POST /admin/reviews/rv-1/moderate')[0]?.json).toEqual({ visible: false });
  });

  it('un administrador sin permiso recibe forbidden como Result', async () => {
    const api = new FakeApi().on('POST /admin/refunds/rf-1/execute', errorBody(403, 'forbidden'));
    const result = await setup(api).useCases.executeRefund.execute({ refundId: 'rf-1', actor });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('forbidden');
  });

  it('reviewAllyApplication, setAllyVisibility y recordExternalContractingWarning', async () => {
    const api = new FakeApi()
      .on('POST /admin/applications/a1/review', okData(null))
      .on('POST /admin/allies/a1/visibility', okData(null))
      .on('POST /admin/allies/a1/warnings', okData({ warnings: 2, removed: true }));
    const { useCases } = setup(api);

    await useCases.reviewAllyApplication.execute({
      allyId: 'a1' as AllyId,
      actor: admin,
      decision: 'reject',
      note: 'Falta INE',
    });
    expect(api.callsTo('POST /admin/applications/a1/review')[0]?.json).toEqual({
      decision: 'reject',
      note: 'Falta INE',
    });

    expect(
      (
        await useCases.setAllyVisibility.execute({
          allyId: 'a1' as AllyId,
          visible: false,
          actor: admin,
        })
      ).ok,
    ).toBe(true);
    expect(api.callsTo('POST /admin/allies/a1/visibility')[0]?.json).toEqual({ visible: false });

    const warned = await useCases.recordExternalContractingWarning.execute({
      allyId: 'a1' as AllyId,
      actor: admin,
      reason: 'Contrató por fuera',
    });
    expect(warned).toEqual({ ok: true, value: { removed: true } });
  });
});

describe('solicitud de alta de aliado (multipart)', () => {
  it('manda los campos con el nombre del Input y un archivo por tipo de documento', async () => {
    const api = new FakeApi().on('POST /ally-applications', okData({ allyId: 'al-1' }, 201));
    const result = await setup(api).useCases.submitAllyApplication.execute({
      actor,
      type: 'chef',
      displayName: 'Mariana Chef',
      yearsOfExperience: 8,
      languages: ['es', 'en'],
      transport: null,
      certifications: 'Cordon Bleu',
      curp: 'ABCD010203HNTRRS09',
      rfc: 'ABCD010203AB1',
      files: { ine: file('ine.jpg'), cv: file('cv.jpg'), professional_photo: file('yo.jpg') },
    });

    expect(result).toEqual({ ok: true, value: { allyId: 'al-1' } });
    const { form, method } = api.calls[0]!;
    expect(method).toBe('POST');
    expect(form?.get('type')).toBe('chef');
    expect(form?.get('displayName')).toBe('Mariana Chef');
    expect(form?.get('yearsOfExperience')).toBe('8');
    expect(form?.getAll('languages[]')).toEqual(['es', 'en']);
    expect(form?.get('certifications')).toBe('Cordon Bleu');
    expect(form?.get('curp')).toBe('ABCD010203HNTRRS09');
    expect(form?.has('transport')).toBe(false);
    expect(form?.has('actor')).toBe(false);
    expect(
      [...form!.keys()].filter((k) => ['ine', 'cv', 'professional_photo'].includes(k)).sort(),
    ).toEqual(['cv', 'ine', 'professional_photo']);
    expect(form?.has('proof_of_address')).toBe(false);
    expect((form?.get('ine') as File).name).toBe('ine.jpg');
  });

  it('una solicitud inválida vuelve como Result (la validación fuerte de archivos es de la API)', async () => {
    const api = new FakeApi().on('POST /ally-applications', errorBody(422, 'upload_invalid'));
    const result = await setup(api).useCases.submitAllyApplication.execute({
      actor,
      type: 'chef',
      displayName: 'M',
      yearsOfExperience: 1,
      languages: [],
      transport: null,
      certifications: null,
      curp: 'x',
      rfc: 'y',
      files: {},
    });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('upload_invalid');
  });
});

describe('casos de uso del panel del aliado sobre HTTP', () => {
  it('updateAllyProfile es PATCH /ally/profile sin actor y devuelve { unpublished }', async () => {
    const api = new FakeApi().on('PATCH /ally/profile', okData({ unpublished: true }));
    const result = await setup(api).useCases.updateAllyProfile.execute({
      actor,
      sourceLocale: 'es',
      headline: { es: 'a', en: '' },
      bio: { es: 'b', en: '' },
      languages: ['es'],
      transport: null,
      certifications: null,
      specialConditions: null,
      maxEventsPerWeek: 3,
      zoneIds: ['z1'],
      cuisineIds: [],
    });
    expect(result).toEqual({ ok: true, value: { unpublished: true } });
    const body = api.calls[0]?.json as Record<string, unknown>;
    expect(body).not.toHaveProperty('actor');
    expect(body).toMatchObject({ sourceLocale: 'es', maxEventsPerWeek: 3, zoneIds: ['z1'] });
  });

  it('las operaciones que pueden despublicar toleran que la API responda null', async () => {
    const api = new FakeApi()
      .on('DELETE /ally/dishes/d-1', okData(null))
      .on('DELETE /ally/packages/p-1', okData({ unpublished: true }))
      .on('PUT /ally/availability', okData(null))
      .on('DELETE /ally/gallery', okData({ unpublished: false }));
    const { useCases } = setup(api);

    expect(await useCases.archiveDish.execute({ actor, dishId: 'd-1' })).toEqual({
      ok: true,
      value: { unpublished: false },
    });
    expect(await useCases.archivePackage.execute({ actor, packageId: 'p-1' })).toEqual({
      ok: true,
      value: { unpublished: true },
    });
    expect(
      await useCases.saveAvailability.execute({
        actor,
        windows: [{ isoWeekday: 1, startMinute: 600, endMinute: 1440 }],
        blockedDates: ['2027-02-01'],
      }),
    ).toEqual({ ok: true, value: { unpublished: false } });
    expect(await useCases.removeGalleryPhoto.execute({ actor, path: 'a/foto.jpg' })).toEqual({
      ok: true,
      value: { unpublished: false },
    });
    expect(api.callsTo('PUT /ally/availability')[0]?.json).toEqual({
      windows: [{ isoWeekday: 1, startMinute: 600, endMinute: 1440 }],
      blockedDates: ['2027-02-01'],
    });
    expect(api.callsTo('DELETE /ally/gallery')[0]?.json).toEqual({ path: 'a/foto.jpg' });
  });

  it('saveDish (POST) y savePackage (PUT) mandan el Input sin actor, con dishId/packageId en el cuerpo', async () => {
    const api = new FakeApi()
      .on('POST /ally/dishes', okData({ dishId: 'd-9' }))
      .on('PUT /ally/packages', okData({ packageId: 'p-9' }));
    const { useCases } = setup(api);

    const dish = await useCases.saveDish.execute({
      actor,
      sourceLocale: 'es',
      dishId: null,
      category: 'main',
      name: { es: 'Pulpo', en: '' },
      description: { es: '', en: '' },
    });
    expect(dish).toEqual({ ok: true, value: { dishId: 'd-9' } });
    expect(api.callsTo('POST /ally/dishes')[0]?.json).toMatchObject({
      dishId: null,
      category: 'main',
    });

    const pkg = await useCases.savePackage.execute({
      actor,
      sourceLocale: 'es',
      packageId: 'p-1',
      name: { es: 'VIP', en: '' },
      description: { es: '', en: '' },
      pairing: { es: '', en: '' },
      includedEquipment: { es: '', en: '' },
      durationMinutes: 180,
      minGuests: 2,
      maxGuests: 10,
      courses: [],
      tiers: [{ minGuests: 2, maxGuests: 10, priceCents: 125000 }],
    });
    expect(pkg).toEqual({ ok: true, value: { packageId: 'p-9' } });
    const body = api.callsTo('PUT /ally/packages')[0]?.json as Record<string, unknown>;
    expect(body['packageId']).toBe('p-1');
    expect(body['tiers']).toEqual([{ minGuests: 2, maxGuests: 10, priceCents: 125000 }]);
    expect(body).not.toHaveProperty('actor');
  });

  it('addGalleryPhoto es un POST multipart con la parte "file"', async () => {
    const api = new FakeApi().on('POST /ally/gallery', okData({ path: 'u/gallery-1.jpg' }, 201));
    const result = await setup(api).useCases.addGalleryPhoto.execute({
      actor,
      file: file('foto.jpg'),
    });
    expect(result).toEqual({ ok: true, value: { path: 'u/gallery-1.jpg' } });
    expect((api.calls[0]?.form?.get('file') as File).name).toBe('foto.jpg');
  });

  it('setAvatar es PUT /ally/avatar enviado como POST con _method=PUT (multipart)', async () => {
    const api = new FakeApi().on('POST /ally/avatar', okData(null));
    const result = await setup(api).useCases.setAvatar.execute({ actor, file: file('yo.jpg') });
    expect(result.ok).toBe(true);
    const call = api.calls[0]!;
    expect(call.form?.get('_method')).toBe('PUT');
    expect((call.form?.get('file') as File).name).toBe('yo.jpg');
  });

  it('publish_blocked conserva los pendientes en details', async () => {
    const api = new FakeApi().on(
      'POST /ally/publish',
      errorBody(422, 'publish_blocked', 'Faltan cosas', {
        issues: ['bio_too_short'],
        invalidPackages: [],
      }),
    );
    const result = await setup(api).useCases.publishAllyProfile.execute({ actor });
    if (result.ok) throw new Error('debía fallar');
    expect(result.error.code).toBe('publish_blocked');
    expect(result.error.details).toEqual({ issues: ['bio_too_short'], invalidPackages: [] });
  });

  it('publish, unpublish, payout-account', async () => {
    const api = new FakeApi()
      .on('POST /ally/publish', okData(null))
      .on('POST /ally/unpublish', okData(null))
      .on('PUT /ally/payout-account', okData(null));
    const { useCases } = setup(api);
    expect((await useCases.publishAllyProfile.execute({ actor })).ok).toBe(true);
    expect((await useCases.unpublishAllyProfile.execute({ actor })).ok).toBe(true);
    expect(
      (await useCases.setPayoutAccount.execute({ actor, clabe: '012345678901234567' })).ok,
    ).toBe(true);
    expect(api.callsTo('PUT /ally/payout-account')[0]?.json).toEqual({
      clabe: '012345678901234567',
    });
  });
});

describe('fachada', () => {
  it('no expone los casos de uso que ejecuta Laravel (webhook y tareas programadas)', () => {
    const { useCases } = setup(new FakeApi());
    for (const name of [
      'processPaymentWebhook',
      'expireOverdueBookings',
      'completeFinishedBookings',
      'sendEventReminders',
    ]) {
      expect(useCases).not.toHaveProperty(name);
    }
  });
});
