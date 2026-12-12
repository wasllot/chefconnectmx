<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingProps;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Reservas de prueba sobre el escenario base (`World`): 4 comensales × $1,500 = $6,000 (comisión $1,080) en el paquete VIP de
 * Mariana, solicitada (`requested`), dentro de 30 días, de 3 horas. Los `$overrides` son nombres de propiedad de `BookingProps`.
 */
trait BookingFixtures
{
    /** Id de la reserva número `$n` (prefijo distinto de `SequentialIds` y de `World`). */
    protected static function bookingId(int $n): string
    {
        return sprintf('00000000-0000-4000-b000-%012d', $n);
    }

    protected static function folio(int $n): string
    {
        return sprintf('CCMX-B%04d', $n);
    }

    /** Instante a partir de una cadena ISO-8601. */
    protected static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function aBooking(World $world, int $n = 1, array $overrides = []): Booking
    {
        $startsAt = $overrides['startsAt'] ?? Time::daysFromNow(30);
        assert($startsAt instanceof DateTimeImmutable);

        $props = new BookingProps(
            id: self::bookingId($n),
            folio: self::folio($n),
            dinerId: $world->dinerId,
            allyId: $world->allyId,
            packageId: $world->packageId,
            zoneId: $world->zoneId,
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
            termsAcceptedAt: Time::now(),
            pricePerPerson: Money::fromCents(150_000),
            total: Money::fromCents(600_000),
            commission: Money::fromCents(108_000),
            allyPayout: Money::fromCents(492_000),
            status: BookingStatus::Requested,
            acceptanceDeadline: Time::hoursFromNow(24),
            paymentDeadline: null,
            nonRefundable: false,
            checkoutUrl: null,
            rejectionReason: null,
            cancelledAt: null,
            cancelledBy: null,
            cancellation: null,
            rescheduleUntil: null,
            reminderSentAt: null,
            acceptedAt: null,
            paidAt: null,
            completedAt: null,
            settledAt: null,
            createdAt: Time::now(),
            updatedAt: Time::now(),
            version: 0,
        );

        return Booking::rehydrate($props->with($overrides));
    }

    /**
     * Reserva que aparta la agenda del aliado entre `$startsAt` y `$endsAt`.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function aHeldBooking(World $world, int $n, string $startsAt, string $endsAt, BookingStatus $status = BookingStatus::Confirmed, array $overrides = []): Booking
    {
        return $this->aBooking($world, $n, [
            'status' => $status,
            'startsAt' => self::at($startsAt),
            'endsAt' => self::at($endsAt),
            ...$overrides,
        ]);
    }

    /**
     * Folios de una lista de reservas, en orden.
     *
     * @param  list<Booking>  $bookings
     * @return list<string>
     */
    protected static function folios(array $bookings): array
    {
        return array_map(static fn (Booking $b): string => $b->props->folio, $bookings);
    }

    /**
     * Compara el objeto JSON de una columna sin depender del orden de las claves (MySQL 8 las reordena; MariaDB no).
     *
     * @param  array<string, mixed>  $expected
     */
    protected function assertJsonObject(array $expected, mixed $json): void
    {
        $actual = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($actual);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    protected function assertSameInstant(DateTimeImmutable $expected, ?DateTimeImmutable $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(MexicoTime::epochMicros($expected), MexicoTime::epochMicros($actual), sprintf(
            'Se esperaba %s y llegó %s',
            $expected->format('Y-m-d\TH:i:s.vP'),
            $actual->format('Y-m-d\TH:i:s.vP'),
        ));
    }
}
