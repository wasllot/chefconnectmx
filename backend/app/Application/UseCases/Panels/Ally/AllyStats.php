<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\RatingAggregate;
use App\Application\UseCases\Panels\CohortMetrics;
use App\Domain\Shared\Money;

/** Estadísticas del aliado en un periodo y la comparación con sus pares (aliados del mismo tipo). */
final readonly class AllyStats
{
    public function __construct(
        public DateRange $range,
        public CohortMetrics $metrics,
        public RatingAggregate $rating,
        public Money $earnings,
        public CohortMetrics $benchmark,
        public RatingAggregate $benchmarkRating,
    ) {}
}
