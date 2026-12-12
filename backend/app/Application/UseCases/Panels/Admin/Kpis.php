<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Domain\Shared\Money;

/** Indicadores de un periodo del tablero (tabla `Kpis` de docs/API-PANELS.md). */
final readonly class Kpis
{
    public function __construct(
        public int $requests,
        public int $accepted,
        public int $paid,
        public int $completed,
        public Money $gmv,
        public Money $commission,
        public ?float $acceptanceRate,
        public ?float $avgResponseMinutes,
        public int $expired,
        public int $cancelled,
        public int $claims,
        public ?float $claimsPer100,
        public int $refundsCount,
        public Money $refundsAmount,
        public ?float $averageRating,
        public int $reviews,
    ) {}
}
