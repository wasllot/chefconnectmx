<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;

/** Rango "desde $X hasta $Y" por persona (RF-01). */
final readonly class PriceRange
{
    public function __construct(
        public Money $from,
        public Money $to,
    ) {}
}
