<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Domain\Booking\Booking;
use App\Domain\Booking\CheckInStep;
use DateTimeImmutable;

/** Resultado del check-in: el paso, su hora (la original si ya estaba marcado) y la reserva guardada. */
final readonly class CheckInBookingOutput
{
    public function __construct(
        public CheckInStep $step,
        public DateTimeImmutable $at,
        public Booking $booking,
    ) {}
}
