<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;

/**
 * Cancelación de una reserva (`CancelBookingInput` del TS). No confundir con `App\Domain\Booking\CancelBookingInput`, que es lo
 * que recibe la entidad `Booking::cancel()`.
 */
final readonly class CancelBookingInput
{
    /**
     * @param  ?CancelledBy  $onBehalfOf  Solo el administrador: en nombre de quién se cancela (de eso depende el reembolso).
     */
    public function __construct(
        public string $bookingId,
        public Actor $actor,
        public CancellationReason $reason,
        public ?CancelledBy $onBehalfOf = null,
    ) {}
}
