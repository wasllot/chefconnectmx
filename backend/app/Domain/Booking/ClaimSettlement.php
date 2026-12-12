<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\Money;

/**
 * Montos con los que se resuelve una reclamación, ya validados por `ClaimResolutionPolicy`: lo que se devuelve al comensal, el
 * crédito que se le reconoce y lo que se descuenta al aliado de sus pagos futuros (cargo pendiente).
 */
final readonly class ClaimSettlement
{
    public function __construct(
        public ClaimOutcome $outcome,
        public Money $refund,
        public Money $credit,
        public Money $allyCharge,
    ) {}
}
