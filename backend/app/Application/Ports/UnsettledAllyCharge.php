<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Money;

/** Cargo a un aliado (comisión de pasarela por cancelar) que aún no se descuenta de ninguna liquidación. */
final readonly class UnsettledAllyCharge
{
    public function __construct(
        public string $refundId,
        public Money $amount,
    ) {}
}
