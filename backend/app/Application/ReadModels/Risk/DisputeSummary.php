<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Shared\Money;

/** Tarjetas de la pantalla de contracargos: en curso, vencidos, por vencer (72 h) y el monto en disputa. */
final readonly class DisputeSummary
{
    public function __construct(
        public int $active,
        public int $overdue,
        public int $dueSoon,
        public Money $activeAmount,
    ) {}
}
