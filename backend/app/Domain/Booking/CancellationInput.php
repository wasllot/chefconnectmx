<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Datos para evaluar una cancelación con `CancellationPolicy::evaluate()`. */
final readonly class CancellationInput
{
    public function __construct(
        public CancelledBy $party,
        public CancellationReason $reason,
        public bool $paid,
        /** Total pagado por el comensal. */
        public Money $total,
        /** Comisión que cobró Mercado Pago sobre ese pago (0 si aún no se conoce). */
        public Money $gatewayFee,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $cancelledAt,
    ) {}
}
