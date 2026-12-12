<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\SeriesMetric;

final readonly class Timeseries
{
    /**
     * @param  list<SeriesPoint>  $points  Todos los periodos del rango, en orden, con 0 si no hubo nada.
     */
    public function __construct(
        public SeriesMetric $metric,
        public Granularity $granularity,
        public DateRange $range,
        public array $points,
    ) {}
}
