<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Actor;
use App\Application\ReadModels\Panels\SeriesMetric;

final readonly class TimeseriesInput
{
    public function __construct(
        public Actor $actor,
        public SeriesMetric $metric,
        public Granularity $granularity = Granularity::Day,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
