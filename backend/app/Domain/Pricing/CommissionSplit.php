<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;

/** Reparto de un monto entre la comisión de ChefConnectMX y el pago al aliado (`commission + allyPayout = amount`). */
final readonly class CommissionSplit
{
    public function __construct(
        public Money $commission,
        public Money $allyPayout,
    ) {}
}
