<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;
use DateTimeImmutable;

/** El comensal (o un administrador) elige la nueva fecha de una reserva con fuerza mayor (`RescheduleBookingInput` del TS). */
final readonly class RescheduleBookingInput
{
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public DateTimeImmutable $newStartsAt,
    ) {}
}
