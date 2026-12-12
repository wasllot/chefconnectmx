<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Risk\PayoutRisk;
use DateTimeImmutable;

/** Estado de pagos de un aliado (M-06), ya evaluado: lo ven el administrador (liquidaciones) y el propio aliado. */
final readonly class PayoutRiskView
{
    public function __construct(
        public string $allyId,
        public string $allyName,
        public PayoutRisk $risk,
        public ?string $clabeLast4,
        public int $changesInWindow,
        public ?DateTimeImmutable $lastChangeAt,
    ) {}
}
