<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Totales del estado de cuenta del aliado (ver `GET /panel/ally/earnings` en docs/API-PANELS.md). */
final readonly class EarningsSummary
{
    public function __construct(
        public Money $gross,
        public Money $commission,
        public Money $allyPayout,
        public Money $pendingCharges,
        public Money $paid,
        public Money $pending,
        public ?DateTimeImmutable $nextPayoutAt,
    ) {}
}
