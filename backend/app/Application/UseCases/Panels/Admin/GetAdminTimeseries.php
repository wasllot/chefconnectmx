<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\ReadModels\Panels\DateRange;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;

/**
 * `GET /panel/admin/timeseries`: una métrica agrupada por día, semana (lunes) o mes en hora local de México, con todos los
 * periodos del rango (cero si no hubo nada). Solo el administrador.
 */
final readonly class GetAdminTimeseries
{
    public const DEFAULT_DAYS = 30;

    public const MAX_POINTS = 400;

    public function __construct(
        private AdminPanelReader $panel,
        private Clock $clock,
    ) {}

    /** @return Result<Timeseries> */
    public function execute(TimeseriesInput $input): Result
    {
        $allowed = $input->actor->requireAdmin();
        if ($allowed->isErr()) {
            return $allowed;
        }
        $resolved = DateRange::resolve($input->from, $input->to, $this->clock->now(), self::DEFAULT_DAYS);
        if ($resolved->isErr()) {
            return $resolved;
        }
        $range = $resolved->value();

        $buckets = $input->granularity->bucketsOf($range);
        if (count($buckets) > self::MAX_POINTS) {
            return Result::fail(
                ErrorCode::ValidationFailed,
                'Demasiados puntos para esa granularidad: elige una más gruesa o un periodo más corto',
                ['fields' => ['granularity' => ['Máximo '.self::MAX_POINTS.' puntos']]],
            );
        }

        $values = array_fill_keys($buckets, 0);
        foreach ($this->panel->series($input->metric, $range) as $event) {
            $bucket = $input->granularity->bucketOf(MexicoTime::toLocalDateTime($event->at)->date);
            if (array_key_exists($bucket, $values)) {
                $values[$bucket] += $event->value;
            }
        }

        $points = [];
        foreach ($values as $bucket => $value) {
            $points[] = new SeriesPoint((string) $bucket, $value);
        }

        return Result::ok(new Timeseries($input->metric, $input->granularity, $range, $points));
    }
}
