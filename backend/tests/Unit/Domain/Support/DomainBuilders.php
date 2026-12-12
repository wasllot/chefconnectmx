<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Support;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingProps;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use Closure;
use DateTimeImmutable;

/**
 * Datos de prueba deterministas del dominio (equivale a `tests/support/builders.ts`).
 * Solo PHP puro: sin base de datos ni Laravel.
 */
final class DomainBuilders
{
    public const DINER = '00000000-0000-4000-8000-0000000000d1';

    public const ALLY = '00000000-0000-4000-8000-0000000000a1';

    public const PACKAGE = '00000000-0000-4000-8000-0000000000b1';

    public const ZONE = '00000000-0000-4000-8000-0000000000c1';

    public const BOOKING = '00000000-0000-4000-8000-0000000000e1';

    /** "Ahora" fijo para pruebas deterministas: domingo 10 de enero de 2027, 12:00 hora de México. */
    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-01-10T18:00:00.000Z');
    }

    public static function hoursFromNow(int|float $hours, ?DateTimeImmutable $from = null): DateTimeImmutable
    {
        return MexicoTime::addHours($from ?? self::now(), $hours);
    }

    public static function daysFromNow(int|float $days, ?DateTimeImmutable $from = null): DateTimeImmutable
    {
        return self::hoursFromNow($days * 24, $from);
    }

    /**
     * Reserva con valores razonables: 4 comensales × $1,250 = $5,000; comisión 18% = $900.
     * `$overrides` son nombres de propiedad de `BookingProps` (p. ej. `['status' => BookingStatus::Accepted]`).
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function aBooking(array $overrides = []): Booking
    {
        $startsAt = $overrides['startsAt'] ?? self::daysFromNow(30);
        assert($startsAt instanceof DateTimeImmutable);

        $defaults = new BookingProps(
            id: self::BOOKING,
            folio: 'CCMX-TEST0001',
            dinerId: self::DINER,
            allyId: self::ALLY,
            packageId: self::PACKAGE,
            zoneId: self::ZONE,
            startsAt: $startsAt,
            endsAt: MexicoTime::addHours($startsAt, 3),
            address: 'Calle Mar 12, Sayulita',
            guests: 4,
            selections: [],
            dietaryRestrictions: null,
            hasHealthRestrictions: false,
            sensitiveDataConsentAt: null,
            notes: null,
            invoice: null,
            termsVersion: 'terms-test',
            termsAcceptedAt: self::hoursFromNow(-24 * 6),
            pricePerPerson: Money::pesos(1250),
            total: Money::pesos(5000),
            commission: Money::pesos(900),
            allyPayout: Money::pesos(4100),
            status: BookingStatus::Confirmed,
            acceptanceDeadline: self::hoursFromNow(-24 * 5),
            paymentDeadline: self::hoursFromNow(-24 * 4),
            nonRefundable: false,
            checkoutUrl: null,
            rejectionReason: null,
            cancelledAt: null,
            cancelledBy: null,
            cancellation: null,
            rescheduleUntil: null,
            reminderSentAt: null,
            acceptedAt: self::hoursFromNow(-24 * 5),
            paidAt: self::hoursFromNow(-24 * 4),
            completedAt: null,
            settledAt: null,
            createdAt: self::hoursFromNow(-24 * 6),
            updatedAt: self::hoursFromNow(-24 * 4),
            version: 1,
        );

        return Booking::rehydrate($defaults->with($overrides));
    }

    /**
     * Generador pseudoaleatorio determinista (LCG, la misma secuencia que el `seededRandom` del TS)
     * para pruebas de propiedades sin dependencias. Devuelve una función que da un número en [0, 1).
     *
     * @return Closure(): float
     */
    public static function seededRandom(int $seed): Closure
    {
        $state = $seed & 0xFFFFFFFF;

        return static function () use (&$state): float {
            $state = ($state * 1664525 + 1013904223) & 0xFFFFFFFF;

            return $state / 0x100000000;
        };
    }
}
