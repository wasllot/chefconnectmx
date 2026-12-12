<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Resultado de `Booking::cancel()`: la reserva ya transicionada y el desenlace calculado por la política. */
final readonly class CancelResult
{
    public function __construct(
        public Booking $booking,
        public CancellationOutcome $outcome,
    ) {}
}
