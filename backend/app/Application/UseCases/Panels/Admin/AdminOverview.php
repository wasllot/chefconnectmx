<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\SupplySnapshot;

/** Tablero del administrador: KPIs del periodo y del anterior, cortes por zona y tipo, y la oferta actual. */
final readonly class AdminOverview
{
    /**
     * @param  list<ZoneBreakdown>  $byZone
     * @param  list<TypeBreakdown>  $byAllyType
     */
    public function __construct(
        public DateRange $range,
        public DateRange $previousRange,
        public Kpis $current,
        public Kpis $previous,
        public array $byZone,
        public array $byAllyType,
        public SupplySnapshot $supply,
    ) {}
}
