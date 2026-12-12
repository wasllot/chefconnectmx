<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\ReadModels\Panels\BookingCohortReader;
use App\Application\ReadModels\Panels\CohortBooking;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\PaidBooking;
use App\Application\UseCases\Panels\CohortMetrics;
use App\Domain\Ally\AllyType;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;

/**
 * `GET /panel/admin/overview`: KPIs del periodo (por omisión, los últimos 30 días locales) y del periodo anterior de la misma
 * duración, cortes por zona y tipo de aliado y la oferta actual. Solo el administrador.
 */
final readonly class GetAdminOverview
{
    public const DEFAULT_DAYS = 30;

    public function __construct(
        private AdminPanelReader $panel,
        private BookingCohortReader $cohorts,
        private Clock $clock,
    ) {}

    /** @return Result<AdminOverview> */
    public function execute(AdminRangeInput $input): Result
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
        $previous = $range->previous();

        $cohort = $this->cohorts->cohort($range);
        $paid = $this->panel->paidIn($range);

        /** @var array<string, array{slug: string, name: string, requests: int, paid: int, gmv: int}> $zones */
        $zones = [];
        /** @var array<string, array{requests: int, paid: int, gmv: int}> $types */
        $types = [];
        foreach ($cohort as $booking) {
            $zones[$booking->zoneId] ??= ['slug' => $booking->zoneSlug, 'name' => $booking->zoneName, 'requests' => 0, 'paid' => 0, 'gmv' => 0];
            $zones[$booking->zoneId]['requests']++;
            $types[$booking->allyType->value] ??= ['requests' => 0, 'paid' => 0, 'gmv' => 0];
            $types[$booking->allyType->value]['requests']++;
            if ($booking->paidAt !== null) {
                $zones[$booking->zoneId]['paid']++;
                $types[$booking->allyType->value]['paid']++;
            }
        }
        foreach ($paid as $booking) {
            $zones[$booking->zoneId] ??= ['slug' => $booking->zoneSlug, 'name' => $booking->zoneName, 'requests' => 0, 'paid' => 0, 'gmv' => 0];
            $zones[$booking->zoneId]['gmv'] += $booking->total->cents;
            $types[$booking->allyType->value] ??= ['requests' => 0, 'paid' => 0, 'gmv' => 0];
            $types[$booking->allyType->value]['gmv'] += $booking->total->cents;
        }

        $byZone = [];
        foreach ($zones as $zoneId => $zone) {
            $byZone[] = new ZoneBreakdown((string) $zoneId, $zone['slug'], $zone['name'], $zone['requests'], $zone['paid'], Money::fromCents($zone['gmv']));
        }
        usort($byZone, static fn (ZoneBreakdown $a, ZoneBreakdown $b): int => [$b->requests, $b->gmv->cents, $a->zoneName] <=> [$a->requests, $a->gmv->cents, $b->zoneName]);

        $byType = [];
        foreach ($types as $type => $totals) {
            $byType[] = new TypeBreakdown(AllyType::from((string) $type), $totals['requests'], $totals['paid'], Money::fromCents($totals['gmv']));
        }
        usort($byType, static fn (TypeBreakdown $a, TypeBreakdown $b): int => [$b->requests, $b->gmv->cents, $a->type->value] <=> [$a->requests, $a->gmv->cents, $b->type->value]);

        return Result::ok(new AdminOverview(
            range: $range,
            previousRange: $previous,
            current: $this->kpis($range, $cohort, $paid),
            previous: $this->kpis($previous),
            byZone: $byZone,
            byAllyType: $byType,
            supply: $this->panel->supply(),
        ));
    }

    /**
     * @param  list<CohortBooking>|null  $cohort
     * @param  list<PaidBooking>|null  $paid
     */
    private function kpis(DateRange $range, ?array $cohort = null, ?array $paid = null): Kpis
    {
        $metrics = CohortMetrics::of($cohort ?? $this->cohorts->cohort($range));
        $paid ??= $this->panel->paidIn($range);
        $activity = $this->panel->activity($range);

        $gmv = 0;
        $commission = 0;
        foreach ($paid as $booking) {
            $gmv += $booking->total->cents;
            if ($booking->keepsCommission()) {
                $commission += $booking->commission->cents;
            }
        }

        return new Kpis(
            requests: $metrics->requests,
            accepted: $metrics->accepted,
            paid: $metrics->paid,
            completed: $metrics->completed,
            gmv: Money::fromCents($gmv),
            commission: Money::fromCents($commission),
            acceptanceRate: $metrics->acceptanceRate,
            avgResponseMinutes: $metrics->avgResponseMinutes,
            expired: $metrics->expired,
            cancelled: $activity->cancelled,
            claims: $activity->claims,
            claimsPer100: $activity->completed === 0 ? null : round($activity->claims / $activity->completed * 100, 2),
            refundsCount: $activity->refundsCount,
            refundsAmount: $activity->refundsAmount,
            averageRating: $activity->averageRating === null ? null : round($activity->averageRating, 2),
            reviews: $activity->reviews,
        );
    }
}
