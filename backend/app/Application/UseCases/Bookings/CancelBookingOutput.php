<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancellationOutcome;

/** Resultado de cancelar (`CancelBookingOutput` del TS): el desenlace calculado por la política y el estado final de la reserva. */
final readonly class CancelBookingOutput
{
    public function __construct(
        public CancellationOutcome $outcome,
        public BookingStatus $status,
    ) {}
}
