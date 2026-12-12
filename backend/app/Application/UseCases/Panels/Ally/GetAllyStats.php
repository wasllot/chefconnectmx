<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\BookingCohortReader;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\UseCases\Panels\CohortMetrics;
use App\Domain\Shared\Result;

/**
 * `GET /panel/ally/stats`: desempeño del aliado en el periodo (por omisión, los últimos 90 días): embudo de las solicitudes creadas
 * en él, tasa de aceptación, tiempo de respuesta, calificación (reseñas visibles del periodo), lo que ganó por servicios
 * realizados y la comparación con los aliados de su mismo tipo.
 */
final readonly class GetAllyStats
{
    public const DEFAULT_DAYS = 90;

    public function __construct(
        private AllyPanelAccess $access,
        private AllyPanelReader $panel,
        private BookingCohortReader $cohorts,
        private Clock $clock,
    ) {}

    /** @return Result<AllyStats> */
    public function execute(AllyPanelInput $input): Result
    {
        $resolved = $this->access->resolve($input->actor, $input->allyId);
        if ($resolved->isErr()) {
            return $resolved;
        }
        $period = DateRange::resolve($input->from, $input->to, $this->clock->now(), self::DEFAULT_DAYS);
        if ($period->isErr()) {
            return $period;
        }
        $range = $period->value();
        $ally = $resolved->value();

        return Result::ok(new AllyStats(
            range: $range,
            metrics: CohortMetrics::of($this->cohorts->cohort($range, allyId: $ally->allyId)),
            rating: $this->cohorts->ratings($range, allyId: $ally->allyId),
            earnings: $this->panel->completedEarnings($ally->allyId, $range),
            benchmark: CohortMetrics::of($this->cohorts->cohort($range, allyType: $ally->type, excludeAllyId: $ally->allyId)),
            benchmarkRating: $this->cohorts->ratings($range, allyType: $ally->type, excludeAllyId: $ally->allyId),
        ));
    }
}
