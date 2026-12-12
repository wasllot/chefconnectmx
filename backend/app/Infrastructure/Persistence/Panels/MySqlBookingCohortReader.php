<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Panels;

use App\Application\ReadModels\Panels\BookingCohortReader;
use App\Application\ReadModels\Panels\CohortBooking;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\RatingAggregate;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/** Cohortes de reservas y calificaciones por periodo (solo lectura). */
final class MySqlBookingCohortReader implements BookingCohortReader
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function cohort(DateRange $range, ?string $allyId = null, ?AllyType $allyType = null, ?string $excludeAllyId = null): array
    {
        $query = $this->db->table('bookings as b')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('zones as z', 'z.id', '=', 'b.zone_id')
            ->select([
                'b.status', 'b.created_at', 'b.accepted_at', 'b.paid_at', 'b.completed_at', 'b.updated_at', 'b.cancelled_by',
                'b.rejection_reason', 'b.total_cents', 'z.id as zone_id', 'z.slug as zone_slug', 'z.name as zone_name', 'a.type as ally_type',
            ]);
        PanelSql::within($query, 'b.created_at', $range);
        $this->scope($query, 'b.ally_id', $allyId, $allyType, $excludeAllyId);

        $bookings = [];
        foreach ($query->orderBy('b.created_at')->orderBy('b.id')->get() as $row) {
            $bookings[] = new CohortBooking(
                status: BookingStatus::from((string) $row->status),
                createdAt: Sql::requireDate($row->created_at),
                acceptedAt: Sql::toDate($row->accepted_at),
                paidAt: Sql::toDate($row->paid_at),
                completedAt: Sql::toDate($row->completed_at),
                updatedAt: Sql::requireDate($row->updated_at),
                cancelledBy: PanelSql::stringOrNull($row->cancelled_by),
                rejectionReason: PanelSql::stringOrNull($row->rejection_reason),
                zoneId: (string) $row->zone_id,
                zoneSlug: (string) $row->zone_slug,
                zoneName: (string) $row->zone_name,
                allyType: AllyType::from((string) $row->ally_type),
                total: Money::fromCents((int) $row->total_cents),
            );
        }

        return $bookings;
    }

    public function ratings(
        DateRange $range,
        ?string $allyId = null,
        ?AllyType $allyType = null,
        ?string $excludeAllyId = null,
        bool $visibleOnly = true,
    ): RatingAggregate {
        $query = $this->db->table('reviews as r')
            ->join('ally_profiles as a', 'a.id', '=', 'r.ally_id')
            ->selectRaw('COUNT(*) as n, AVG(r.rating) as average');
        PanelSql::within($query, 'r.created_at', $range);
        $this->scope($query, 'r.ally_id', $allyId, $allyType, $excludeAllyId);
        if ($visibleOnly) {
            $query->where('r.visible', true);
        }
        $row = $query->first();
        $count = (int) ($row->n ?? 0);

        return new RatingAggregate($count === 0 ? null : round((float) $row->average, 2), $count);
    }

    private function scope(Builder $query, string $allyColumn, ?string $allyId, ?AllyType $allyType, ?string $excludeAllyId): void
    {
        if ($allyId !== null) {
            $query->where($allyColumn, $allyId);
        }
        if ($allyType !== null) {
            $query->where('a.type', $allyType->value);
        }
        if ($excludeAllyId !== null) {
            $query->where($allyColumn, '<>', $excludeAllyId);
        }
    }
}
