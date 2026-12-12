<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Datos para cancelar una reserva con `Booking::cancel()`. */
final readonly class CancelBookingInput
{
    public function __construct(
        public CancelledBy $party,
        public CancellationReason $reason,
        /** Comisión que cobró Mercado Pago sobre el pago (0 si aún no se conoce). */
        public Money $gatewayFee,
        public DateTimeImmutable $now,
    ) {}
}
