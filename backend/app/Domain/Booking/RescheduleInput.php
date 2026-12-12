<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DateTimeImmutable;

/** Datos para reprogramar una reserva con fuerza mayor (`Booking::reschedule()`). */
final readonly class RescheduleInput
{
    public function __construct(
        public DateTimeImmutable $newStartsAt,
        public int $durationMinutes,
        public DateTimeImmutable $now,
    ) {}
}
