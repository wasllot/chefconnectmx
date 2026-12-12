<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;

/** El aliado (o un administrador) rechaza una solicitud (`RejectBookingRequestInput` del TS). */
final readonly class RejectBookingRequestInput
{
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public ?string $reason = null,
    ) {}
}
