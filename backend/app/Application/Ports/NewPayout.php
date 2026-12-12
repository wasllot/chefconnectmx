<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Datos de una liquidación (pago al aliado) por transferencia. */
final readonly class NewPayout
{
    /**
     * @param  list<string>  $bookingIds  Reservas que cubre este pago.
     */
    public function __construct(
        public string $id,
        public string $allyId,
        public Money $amount,
        public DateTimeImmutable $paidAt,
        public string $transferReference,
        public string $registeredBy,
        public array $bookingIds,
    ) {}
}
