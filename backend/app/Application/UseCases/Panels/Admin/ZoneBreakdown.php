<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Domain\Shared\Money;

/** Corte del tablero por zona. */
final readonly class ZoneBreakdown
{
    public function __construct(
        public string $zoneId,
        public string $zoneSlug,
        public string $zoneName,
        public int $requests,
        public int $paid,
        public Money $gmv,
    ) {}
}
