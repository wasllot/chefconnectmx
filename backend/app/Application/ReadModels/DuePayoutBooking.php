<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Una reserva concluida cuyo pago al aliado ya procede (dentro de `DuePayoutGroup`). */
final readonly class DuePayoutBooking
{
    public function __construct(
        public string $bookingId,
        public string $folio,
        public DateTimeImmutable $endedAt,
        public Money $allyPayout,
    ) {}
}
