<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

/** La solicitud creada (`SubmitBookingRequestOutput` del TS). */
final readonly class SubmitBookingRequestOutput
{
    public function __construct(
        public string $bookingId,
        public string $folio,
    ) {}
}
