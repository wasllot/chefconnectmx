<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Domain\Ally\AllyType;
use App\Domain\Shared\Money;

/** Corte del tablero por tipo de aliado. */
final readonly class TypeBreakdown
{
    public function __construct(
        public AllyType $type,
        public int $requests,
        public int $paid,
        public Money $gmv,
    ) {}
}
