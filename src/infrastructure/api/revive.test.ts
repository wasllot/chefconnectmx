import { describe, expect, it } from 'vitest';
import { Booking } from '@/domain/booking/booking';
import { Money } from '@/domain/shared/money';
import { aBookingView, toBookingViewDto } from '../../../tests/support/fake-api';
import { ApiError } from './api-client';
import {
  reviveAllyListItem,
  reviveAllyProfileView,
  reviveBooking,
  reviveBookingView,
  reviveCancelOutput,
  reviveCancellationOutcome,
  reviveDuePayoutGroup,
  reviveOutboxMessage,
  revivePaymentAnomalyView,
  revivePublicSlug,
  reviveRefundView,
  reviveRegisterPayoutOutput,
  reviveStudioView,
  toDate,
  toDateOrNull,
  toMoney,
  type BookingDto,
} from './revive';

describe('fechas y dinero', () => {
  it('toDate interpreta ISO-8601 con milisegundos y Z; lo demás rompe el contrato', () => {
    expect(toDate('2027-01-10T18:00:00.000Z').getTime()).toBe(Date.UTC(2027, 0, 10, 18));
    expect(() => toDate('no es fecha')).toThrow(ApiError);
    expect(() => toDate(1_800_000_000)).toThrow(ApiError);
    expect(() => toDate(undefined)).toThrow(ApiError);
  });

  it('toDateOrNull respeta el null explícito', () => {
    expect(toDateOrNull(null)).toBeNull();
    expect(toDateOrNull(undefined)).toBeNull();
    expect(toDateOrNull('2027-01-10T18:00:00.000Z')).toBeInstanceOf(Date);
  });

  it('toMoney exige centavos enteros: un decimal o una cadena es un error, nunca se redondea', () => {
    expect(toMoney(125000).cents).toBe(125000);
    expect(toMoney(0)).toBe(Money.ZERO);
    expect(toMoney(-500).cents).toBe(-500);
    expect(() => toMoney(1250.5)).toThrow(/centavos/);
    expect(() => toMoney('125000')).toThrow(ApiError);
    expect(() => toMoney(null)).toThrow(ApiError);
    expect(() => toMoney(Number.MAX_SAFE_INTEGER + 2)).toThrow(ApiError);
  });
});

describe('reservas', () => {
  it('una reserva que viaja por JSON se reconstruye idéntica (fechas, Money y cancelación)', () => {
    const view = aBookingView();
    const dto = toBookingViewDto(view);

    // Lo que sale en el cable respeta las reglas de serialización.
    expect(dto.booking['startsAt']).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/);
    expect(dto.booking['total']).toBe(500000);
    expect((dto.booking['cancellation'] as Record<string, unknown>)['refund']).toBe(250000);

    const revived = reviveBookingView(dto as never);
    expect(revived.booking).toBeInstanceOf(Booking);
    expect(revived).toEqual(view);
    expect(revived.booking.props.total).toBeInstanceOf(Money);
    expect(revived.booking.props.startsAt).toBeInstanceOf(Date);
    expect(revived.booking.props.cancellation?.refund.cents).toBe(250000);
    expect(revived.booking.props.rescheduleUntil?.toISOString()).toBe('2027-07-10T18:00:00.000Z');
  });

  it('con valores nulos (reserva recién solicitada) conserva los null', () => {
    const view = aBookingView();
    const props = {
      ...view.booking.props,
      status: 'requested' as const,
      cancellation: null,
      rescheduleUntil: null,
      paymentDeadline: null,
      acceptedAt: null,
      paidAt: null,
      checkoutUrl: null,
    };
    const dto = JSON.parse(JSON.stringify(props)) as BookingDto;
    const booking = reviveBooking(dto);
    expect(booking.props.cancellation).toBeNull();
    expect(booking.props.rescheduleUntil).toBeNull();
    expect(booking.props.paymentDeadline).toBeNull();
    expect(booking.status).toBe('requested');
  });

  it('la cancelación también se entiende con las claves de la base (refundCents…)', () => {
    const outcome = reviveCancellationOutcome({
      kind: 'refund',
      party: 'ally',
      tier: 'ally_fault',
      refundCents: 500000,
      retainedCents: 0,
      commissionCents: 0,
      allyPayoutCents: 0,
      allyChargeCents: 4060,
      gatewayFeeBearer: 'ally',
      offerAlternativeAlly: true,
    } as never);
    expect(outcome).toMatchObject({
      kind: 'refund',
      tier: 'ally_fault',
      offerAlternativeAlly: true,
    });
    if (outcome.kind !== 'refund') throw new Error('debía ser reembolso');
    expect(outcome.refund.cents).toBe(500000);
    expect(outcome.allyCharge.cents).toBe(4060);
  });

  it('el resultado de cancelar cubre los tres casos: reembolso, reprogramación y sin cargo', () => {
    expect(reviveCancelOutput({ outcome: { kind: 'no_charge' }, status: 'cancelled' })).toEqual({
      outcome: { kind: 'no_charge' },
      status: 'cancelled',
    });

    const reschedule = reviveCancelOutput({
      outcome: { kind: 'reschedule', rescheduleUntil: '2027-07-10T18:00:00.000Z' },
      status: 'confirmed',
    });
    expect(reschedule.outcome).toEqual({
      kind: 'reschedule',
      rescheduleUntil: new Date('2027-07-10T18:00:00.000Z'),
    });

    const refund = reviveCancelOutput({
      outcome: {
        kind: 'refund',
        party: 'diner',
        tier: 'full',
        refund: 480000,
        retained: 0,
        commission: 0,
        allyPayout: 0,
        allyCharge: 0,
        gatewayFeeBearer: 'diner',
        offerAlternativeAlly: false,
      },
      status: 'cancelled',
    });
    expect(refund.status).toBe('cancelled');
    if (refund.outcome.kind !== 'refund') throw new Error('debía ser reembolso');
    expect(refund.outcome.refund).toEqual(Money.fromCents(480000));
  });

  it('un desenlace de cancelación desconocido rompe el contrato', () => {
    expect(() => reviveCancellationOutcome({ kind: 'otra_cosa' } as never)).toThrow(ApiError);
  });
});

describe('catálogo', () => {
  const item = {
    id: 'a1',
    slug: 'mariana-chef',
    type: 'chef',
    displayName: 'Mariana',
    headline: { es: 'Cocina', en: 'Cooking' },
    avatarPath: 'demo/mariana/avatar.jpg',
    zones: [{ id: 'z1', slug: 'sayulita', name: 'Sayulita' }],
    cuisines: [],
    rating: { average: 4.8, count: 12 },
    priceRange: { from: 120000, to: 250000 },
  } as const;

  it('la tarjeta del catálogo recupera su rango de precios como Money (o null)', () => {
    const revived = reviveAllyListItem(item as never);
    expect(revived.priceRange?.from).toEqual(Money.fromCents(120000));
    expect(revived.priceRange?.to).toEqual(Money.fromCents(250000));
    expect(reviveAllyListItem({ ...item, priceRange: null } as never).priceRange).toBeNull();
  });

  it('el perfil público reconstruye los precios de los escalones y las fechas de las reseñas', () => {
    const profile = reviveAllyProfileView({
      ...item,
      bio: { es: 'b', en: 'b' },
      experienceYears: 8,
      languages: ['es'],
      galleryPaths: ['demo/mariana/1.jpg'],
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
          photoPath: null,
          courses: [],
          tiers: [{ minGuests: 2, maxGuests: 10, pricePerPerson: 125000 }],
        },
      ],
      reviews: [
        { rating: 5, comment: null, reviewerName: 'Ana L.', createdAt: '2027-01-02T10:00:00.000Z' },
      ],
    } as never);
    expect(profile.packages[0]?.tiers[0]?.pricePerPerson).toEqual(Money.fromCents(125000));
    expect(profile.reviews[0]?.createdAt).toEqual(new Date('2027-01-02T10:00:00.000Z'));
    expect(profile.priceRange?.from.cents).toBe(120000);
    expect(profile.avatarPath).toBe('demo/mariana/avatar.jpg');
  });

  it('los slugs públicos traen la fecha de actualización como Date', () => {
    expect(
      revivePublicSlug({ type: 'chef', slug: 'a', updatedAt: '2027-01-02T10:00:00.000Z' }),
    ).toEqual({ type: 'chef', slug: 'a', updatedAt: new Date('2027-01-02T10:00:00.000Z') });
  });
});

describe('panel del aliado y administración', () => {
  it('el estudio recupera publishedAt y los rangos sugeridos como Money; los precios de escalón siguen en centavos', () => {
    const studio = reviveStudioView({
      publishedAt: '2027-01-02T10:00:00.000Z',
      guidelines: [
        { allyType: 'chef', packageKind: 'vip', suggestedMin: 100000, suggestedMax: 300000 },
      ],
      packages: [{ tiers: [{ minGuests: 2, maxGuests: 4, priceCents: 125000 }] }],
    } as never);
    expect(studio.publishedAt).toEqual(new Date('2027-01-02T10:00:00.000Z'));
    expect(studio.guidelines[0]?.suggestedMax).toEqual(Money.fromCents(300000));
    expect(studio.packages[0]?.tiers[0]?.priceCents).toBe(125000);
    expect(reviveStudioView({ publishedAt: null, guidelines: [] } as never).publishedAt).toBeNull();
  });

  it('reembolso, anomalía y liquidación recuperan Money y fechas', () => {
    const refund = reviveRefundView({
      id: 'r1',
      bookingId: 'b1',
      folio: 'CCMX-1',
      dinerName: 'Carla',
      amount: 250000,
      allyCharge: 4060,
      reason: 'x',
      createdAt: '2027-01-03T10:00:00.000Z',
    } as never);
    expect(refund.amount).toEqual(Money.fromCents(250000));
    expect(refund.createdAt).toBeInstanceOf(Date);

    const anomaly = revivePaymentAnomalyView({
      paymentId: 'p1',
      bookingId: 'b1',
      folio: 'CCMX-1',
      anomaly: 'amount_mismatch',
      providerPaymentId: 'mp1',
      amount: 400000,
      bookingTotal: 500000,
      dinerName: 'Carla',
      createdAt: '2027-01-03T10:00:00.000Z',
    } as never);
    expect(anomaly.bookingTotal).toEqual(Money.fromCents(500000));

    const group = reviveDuePayoutGroup({
      allyId: 'a1',
      allyName: 'Mariana',
      clabe: '012345678901234567',
      gross: 410000,
      pendingCharges: 4060,
      bookings: [
        {
          bookingId: 'b1',
          folio: 'CCMX-1',
          endedAt: '2027-01-05T10:00:00.000Z',
          allyPayout: 410000,
        },
      ],
    } as never);
    expect(group.gross).toEqual(Money.fromCents(410000));
    expect(group.bookings[0]?.endedAt).toEqual(new Date('2027-01-05T10:00:00.000Z'));
    expect(group.bookings[0]?.allyPayout).toEqual(Money.fromCents(410000));
  });

  it('el resultado de registrar una liquidación son tres Money', () => {
    const out = reviveRegisterPayoutOutput({
      payoutId: 'po1',
      gross: 410000,
      deductions: 4060,
      net: 405940,
    });
    expect(out.net).toEqual(Money.fromCents(405940));
    expect(out.deductions).toEqual(Money.fromCents(4060));
    expect(() =>
      reviveRegisterPayoutOutput({ payoutId: 'x', gross: 1.5, deductions: 0, net: 0 }),
    ).toThrow(ApiError);
  });

  it('un correo de la bandeja de desarrollo trae createdAt como Date', () => {
    const message = reviveOutboxMessage({
      to: 'a@b.c',
      subject: 's',
      text: 't',
      html: '<p>t</p>',
      createdAt: '2027-01-01T00:00:00.000Z',
    });
    expect(message.createdAt).toEqual(new Date('2027-01-01T00:00:00.000Z'));
  });
});
