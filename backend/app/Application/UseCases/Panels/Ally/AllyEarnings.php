<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyCharge;
use App\Application\ReadModels\Panels\AllyPayoutRow;

/** Estado de cuenta del aliado. */
final readonly class AllyEarnings
{
    /**
     * @param  list<EarningItem>  $items
     * @param  list<AllyCharge>  $charges
     * @param  list<AllyPayoutRow>  $payouts
     */
    public function __construct(
        public int $payoutDelayHours,
        public EarningsSummary $summary,
        public array $items,
        public array $charges,
        public array $payouts,
    ) {}
}
