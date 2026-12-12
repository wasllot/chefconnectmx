<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;

/**
 * El aliado (o un administrador) acepta una solicitud (`AcceptBookingRequestInput` del TS). Si la solicitud trae alergias, el
 * aliado debe confirmar expresamente que puede atenderlas (`allergiesConfirmed`, P-05).
 */
final readonly class AcceptBookingRequestInput
{
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public bool $allergiesConfirmed = false,
    ) {}
}
