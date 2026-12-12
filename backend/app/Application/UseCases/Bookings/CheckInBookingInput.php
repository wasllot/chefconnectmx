<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;
use App\Domain\Booking\CheckInStep;

/** El aliado marca un paso del check-in de su reserva (A-04). */
final readonly class CheckInBookingInput
{
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public CheckInStep $step,
    ) {}
}
