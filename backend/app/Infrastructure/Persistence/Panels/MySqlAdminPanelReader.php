<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Panels;

use App\Application\Ports\ClaimStatus;
use App\Application\Ports\RefundStatus;
use App\Application\ReadModels\Panels\ActivityTotals;
use App\Application\ReadModels\Panels\AdminAllyRow;
use App\Application\ReadModels\Panels\AdminBookingRow;
use App\Application\ReadModels\Panels\AdminClaimRow;
use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\ReadModels\Panels\AdminPayoutRow;
use App\Application\ReadModels\Panels\AdminRefundRow;
use App\Application\ReadModels\Panels\AdminReviewRow;
use App\Application\ReadModels\Panels\AdminTable;
use App\Application\ReadModels\Panels\AdminUserRow;
use App\Application\ReadModels\Panels\AuditRow;
use App\Application\ReadModels\Panels\BookingTimeline;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Panels\PaidBooking;
use App\Application\ReadModels\Panels\SeriesMetric;
use App\Application\ReadModels\Panels\SupplySnapshot;
use App\Application\ReadModels\Panels\TableFilters;
use App\Application\ReadModels\Panels\TimedValue;
use App\Application\ReadModels\Panels\TimelineEvent;
use App\Application\ReadModels\Panels\UnconfirmedAttendance;
use App\Application\UserRole;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Lado de lectura del panel de administración (F4) con el query builder. Solo lee: tablas paginadas con búsqueda, filtros y orden
 * estable, agregados del tablero y la línea de tiempo de una reserva.
 */
final class MySqlAdminPanelReader implements AdminPanelReader
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    public function __construct(private readonly ConnectionInterface $db) {}

    // ---- Tablero ---------------------------------------------------------------------------------

    public function paidIn(DateRange $range): array
    {
        $query = $this->db->table('bookings as b')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('zones as z', 'z.id', '=', 'b.zone_id')
            ->select(['b.paid_at', 'b.status', 'b.total_cents', 'b.commission_cents', 'z.id as zone_id', 'z.slug as zone_slug', 'z.name as zone_name', 'a.type as ally_type'])
            ->whereNotNull('b.paid_at');
        PanelSql::within($query, 'b.paid_at', $range);

        $paid = [];
        foreach ($query->orderBy('b.paid_at')->orderBy('b.id')->get() as $row) {
            $paid[] = new PaidBooking(
                paidAt: Sql::requireDate($row->paid_at),
                status: BookingStatus::from((string) $row->status),
                total: Money::fromCents((int) $row->total_cents),
                commission: Money::fromCents((int) $row->commission_cents),
                zoneId: (string) $row->zone_id,
                zoneSlug: (string) $row->zone_slug,
                zoneName: (string) $row->zone_name,
                allyType: AllyType::from((string) $row->ally_type),
            );
        }

        return $paid;
    }

    public function activity(DateRange $range): ActivityTotals
    {
        $count = function (string $table, string $column) use ($range): int {
            $query = $this->db->table($table);
            PanelSql::within($query, $column, $range);

            return $query->count();
        };

        $refunds = $this->db->table('refunds')->selectRaw('COUNT(*) as n, COALESCE(SUM(amount_cents), 0) as total')
            ->where('status', '<>', RefundStatus::Failed->value);
        PanelSql::within($refunds, 'created_at', $range);
        $refundRow = $refunds->first();

        $reviews = $this->db->table('reviews')->selectRaw('COUNT(*) as n, AVG(rating) as average');
        PanelSql::within($reviews, 'created_at', $range);
        $reviewRow = $reviews->first();
        $reviewCount = (int) ($reviewRow->n ?? 0);

        return new ActivityTotals(
            cancelled: $count('bookings', 'cancelled_at'),
            claims: $count('claims', 'created_at'),
            completed: $count('bookings', 'completed_at'),
            refundsCount: (int) ($refundRow->n ?? 0),
            refundsAmount: Money::fromCents((int) ($refundRow->total ?? 0)),
            reviews: $reviewCount,
            averageRating: $reviewCount === 0 ? null : (float) $reviewRow->average,
        );
    }

    public function supply(): SupplySnapshot
    {
        $approved = $this->db->table('ally_profiles')->where('status', AllyStatus::Approved->value);

        return new SupplySnapshot(
            approvedAllies: (clone $approved)->count(),
            publishedAllies: (clone $approved)->whereNotNull('published_at')->count(),
            pendingApplications: $this->db->table('ally_profiles')->where('status', AllyStatus::Pending->value)->count(),
        );
    }

    public function series(SeriesMetric $metric, DateRange $range): array
    {
        [$table, $column, $value] = match ($metric) {
            SeriesMetric::Requests => ['bookings', 'created_at', null],
            SeriesMetric::Paid => ['bookings', 'paid_at', null],
            SeriesMetric::Gmv => ['bookings', 'paid_at', 'total_cents'],
            SeriesMetric::Commission => ['bookings', 'paid_at', 'commission_cents'],
            SeriesMetric::Completed => ['bookings', 'completed_at', null],
            SeriesMetric::Cancelled => ['bookings', 'cancelled_at', null],
            SeriesMetric::Claims => ['claims', 'created_at', null],
        };
        $query = $this->db->table($table)->select([$column.' as at'])->whereNotNull($column);
        if ($value !== null) {
            $query->addSelect([$value.' as value']);
        }
        if ($metric === SeriesMetric::Commission) {
            $query->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::Refunded->value]);
        }
        PanelSql::within($query, $column, $range);

        $events = [];
        foreach ($query->orderBy($column)->get() as $row) {
            $events[] = new TimedValue(Sql::requireDate($row->at), $value === null ? 1 : (int) $row->value);
        }

        return $events;
    }

    // ---- Tablas ----------------------------------------------------------------------------------

    public function bookings(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('bookings as b')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('packages as p', 'p.id', '=', 'b.package_id')
            ->join('zones as z', 'z.id', '=', 'b.zone_id');
        if ($filters->statuses !== []) {
            $base->whereIn('b.status', $filters->statuses);
        }
        if ($filters->allyType !== null) {
            $base->where('a.type', $filters->allyType->value);
        }
        if ($filters->zone !== null) {
            $base->where('z.slug', $filters->zone);
        }
        if ($filters->allyId !== null) {
            $base->where('b.ally_id', $filters->allyId);
        }
        if ($filters->dinerId !== null) {
            $base->where('b.diner_id', $filters->dinerId);
        }
        PanelSql::within($base, $filters->dateField === 'createdAt' ? 'b.created_at' : 'b.starts_at', $filters->range);
        PanelSql::search($base, $page->q, ['b.folio', 'd.full_name', 'd.email', 'a.display_name']);

        [$sort, $descending] = AdminTable::Bookings->orderOf($page);
        $column = match ($sort) {
            'startsAt' => 'b.starts_at',
            'total' => 'b.total_cents',
            'folio' => 'b.folio',
            'status' => 'b.status',
            default => 'b.created_at',
        };

        return PanelSql::page($base, $page, $column, $descending, 'b.id', static function (Builder $query): void {
            $query->select([
                'b.id', 'b.folio', 'b.status', 'b.created_at', 'b.starts_at', 'b.ends_at', 'b.guests', 'b.total_cents', 'b.commission_cents',
                'b.ally_payout_cents', 'b.acceptance_deadline', 'b.payment_deadline', 'b.paid_at', 'b.cancelled_at', 'b.cancelled_by',
                'd.id as diner_id', 'd.full_name as diner_name', 'd.email as diner_email',
                'a.id as ally_id', 'a.display_name', 'a.slug as ally_slug', 'a.type as ally_type',
                'p.id as package_id', 'p.name_es', 'p.name_en', 'z.id as zone_id', 'z.slug as zone_slug', 'z.name as zone_name',
            ])
                ->selectRaw('EXISTS(SELECT 1 FROM claims c WHERE c.booking_id = b.id AND c.status = ?) as has_open_claim', [ClaimStatus::Open->value])
                ->selectRaw('EXISTS(SELECT 1 FROM reviews r WHERE r.booking_id = b.id) as has_review');
        }, static fn (object $row): AdminBookingRow => new AdminBookingRow(
            id: (string) $row->id,
            folio: (string) $row->folio,
            status: BookingStatus::from((string) $row->status),
            createdAt: Sql::requireDate($row->created_at),
            startsAt: Sql::requireDate($row->starts_at),
            endsAt: Sql::requireDate($row->ends_at),
            guests: (int) $row->guests,
            total: Money::fromCents((int) $row->total_cents),
            commission: Money::fromCents((int) $row->commission_cents),
            allyPayout: Money::fromCents((int) $row->ally_payout_cents),
            acceptanceDeadline: Sql::requireDate($row->acceptance_deadline),
            paymentDeadline: Sql::toDate($row->payment_deadline),
            paidAt: Sql::toDate($row->paid_at),
            cancelledAt: Sql::toDate($row->cancelled_at),
            cancelledBy: PanelSql::stringOrNull($row->cancelled_by),
            dinerId: (string) $row->diner_id,
            dinerName: (string) $row->diner_name,
            dinerEmail: (string) $row->diner_email,
            allyId: (string) $row->ally_id,
            allyName: (string) $row->display_name,
            allySlug: (string) $row->ally_slug,
            allyType: AllyType::from((string) $row->ally_type),
            packageId: (string) $row->package_id,
            packageName: new LocalizedText((string) $row->name_es, (string) $row->name_en),
            zoneId: (string) $row->zone_id,
            zoneSlug: (string) $row->zone_slug,
            zoneName: (string) $row->zone_name,
            hasOpenClaim: (bool) $row->has_open_claim,
            hasReview: (bool) $row->has_review,
        ));
    }

    public function allies(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('ally_profiles as a')->join('users as u', 'u.id', '=', 'a.user_id');
        if ($filters->statuses !== []) {
            $base->whereIn('a.status', $filters->statuses);
        }
        if ($filters->allyType !== null) {
            $base->where('a.type', $filters->allyType->value);
        }
        if ($filters->published === true) {
            $base->whereNotNull('a.published_at');
        } elseif ($filters->published === false) {
            $base->whereNull('a.published_at');
        }
        if ($filters->zone !== null) {
            $zone = $filters->zone;
            $base->whereExists(static fn (Builder $exists): Builder => $exists->selectRaw('1')->from('ally_zones as az')
                ->join('zones as zz', 'zz.id', '=', 'az.zone_id')
                ->whereColumn('az.ally_id', 'a.id')
                ->where('zz.slug', $zone));
        }
        PanelSql::search($base, $page->q, ['a.display_name', 'a.slug', 'u.email', 'u.full_name']);

        [$sort, $descending] = AdminTable::Allies->orderOf($page);
        $column = match ($sort) {
            'createdAt' => 'a.created_at',
            'rating' => 'rating_avg',
            'completed' => 'completed_count',
            'warnings' => 'warnings_count',
            default => 'a.display_name',
        };

        $bookingsOf = fn (): Builder => $this->db->table('bookings as bk')->selectRaw('COUNT(*)')->whereColumn('bk.ally_id', 'a.id');
        $result = PanelSql::page($base, $page, $column, $descending, 'a.id', function (Builder $query) use ($bookingsOf): void {
            $query->select([
                'a.id', 'a.user_id', 'a.display_name', 'a.slug', 'a.type', 'a.status', 'a.published_at', 'a.approved_at', 'a.created_at',
                'u.email', 'u.phone',
            ])
                ->selectSub($this->db->table('ally_warnings as w')->selectRaw('COUNT(*)')->whereColumn('w.ally_id', 'a.id'), 'warnings_count')
                ->selectSub($this->db->table('reviews as rv')->selectRaw('AVG(rv.rating)')->whereColumn('rv.ally_id', 'a.id')->where('rv.visible', true), 'rating_avg')
                ->selectSub($this->db->table('reviews as rc')->selectRaw('COUNT(*)')->whereColumn('rc.ally_id', 'a.id')->where('rc.visible', true), 'reviews_count')
                ->selectSub($bookingsOf(), 'requests_count')
                ->selectSub($bookingsOf()->whereIn('bk.status', [BookingStatus::Completed->value, BookingStatus::Settled->value]), 'completed_count')
                ->selectSub($bookingsOf()->whereNotNull('bk.accepted_at'), 'accepted_count')
                ->selectSub($bookingsOf()->where('bk.status', BookingStatus::Rejected->value), 'rejected_count')
                ->selectSub($bookingsOf()->where('bk.status', BookingStatus::Expired->value)->whereNull('bk.accepted_at'), 'expired_count')
                ->selectRaw('EXISTS(SELECT 1 FROM ally_private_details pd WHERE pd.ally_id = a.id AND pd.clabe IS NOT NULL) as has_clabe');
        }, static function (object $row): AdminAllyRow {
            $accepted = (int) $row->accepted_count;
            $responded = $accepted + (int) $row->rejected_count + (int) $row->expired_count;

            return new AdminAllyRow(
                allyId: (string) $row->id,
                userId: (string) $row->user_id,
                displayName: (string) $row->display_name,
                slug: (string) $row->slug,
                type: AllyType::from((string) $row->type),
                status: AllyStatus::from((string) $row->status),
                publishedAt: Sql::toDate($row->published_at),
                approvedAt: Sql::toDate($row->approved_at),
                createdAt: Sql::requireDate($row->created_at),
                email: (string) $row->email,
                phone: (string) $row->phone,
                warnings: (int) $row->warnings_count,
                zones: [],
                hasPayoutAccount: (bool) $row->has_clabe,
                rating: $row->rating_avg === null ? null : round((float) $row->rating_avg, 2),
                reviews: (int) $row->reviews_count,
                requests: (int) $row->requests_count,
                completed: (int) $row->completed_count,
                acceptanceRate: $responded === 0 ? null : round($accepted / $responded, 4),
            );
        });

        if ($result->items === []) {
            return $result;
        }
        /** @var array<string, list<string>> $zones */
        $zones = [];
        foreach ($this->db->table('ally_zones as az')
            ->join('zones as z', 'z.id', '=', 'az.zone_id')
            ->select(['az.ally_id', 'z.name'])
            ->whereIn('az.ally_id', array_map(static fn (AdminAllyRow $row): string => $row->allyId, $result->items))
            ->orderBy('z.name')
            ->get() as $zone) {
            $zones[(string) $zone->ally_id][] = (string) $zone->name;
        }

        return new Page(array_map(static fn (AdminAllyRow $row): AdminAllyRow => new AdminAllyRow(
            $row->allyId, $row->userId, $row->displayName, $row->slug, $row->type, $row->status, $row->publishedAt, $row->approvedAt,
            $row->createdAt, $row->email, $row->phone, $row->warnings, $zones[$row->allyId] ?? [], $row->hasPayoutAccount, $row->rating,
            $row->reviews, $row->requests, $row->completed, $row->acceptanceRate,
        ), $result->items), $result->total, $result->page, $result->perPage);
    }

    public function users(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('users as u')->leftJoin('ally_profiles as ap', 'ap.user_id', '=', 'u.id');
        if ($filters->roles !== []) {
            $base->whereIn('u.role', array_map(static fn (UserRole $role): string => $role->value, $filters->roles));
        }
        PanelSql::search($base, $page->q, ['u.full_name', 'u.email', 'u.phone']);

        [$sort, $descending] = AdminTable::Users->orderOf($page);
        $column = match ($sort) {
            'name' => 'u.full_name',
            'email' => 'u.email',
            'role' => 'u.role',
            default => 'u.created_at',
        };

        return PanelSql::page($base, $page, $column, $descending, 'u.id', function (Builder $query): void {
            $query->select(['u.id', 'u.full_name', 'u.email', 'u.phone', 'u.role', 'u.locale', 'u.email_verified_at', 'u.created_at', 'ap.id as ally_id'])
                ->selectSub($this->db->table('bookings as bk')->selectRaw('COUNT(*)')->whereColumn('bk.diner_id', 'u.id'), 'bookings_count');
        }, static fn (object $row): AdminUserRow => new AdminUserRow(
            id: (string) $row->id,
            fullName: (string) $row->full_name,
            email: (string) $row->email,
            phone: (string) $row->phone,
            role: UserRole::tryFrom((string) $row->role) ?? UserRole::Diner,
            locale: (string) $row->locale,
            emailVerified: $row->email_verified_at !== null,
            createdAt: Sql::requireDate($row->created_at),
            allyId: PanelSql::stringOrNull($row->ally_id),
            bookings: (int) $row->bookings_count,
        ));
    }

    public function refunds(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('refunds as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->leftJoin('users as e', 'e.id', '=', 'r.executed_by');
        if ($filters->statuses !== []) {
            $base->whereIn('r.status', $filters->statuses);
        }
        PanelSql::within($base, 'r.created_at', $filters->range);
        PanelSql::search($base, $page->q, ['b.folio', 'd.full_name', 'r.reason']);

        [$sort, $descending] = AdminTable::Refunds->orderOf($page);
        $column = match ($sort) {
            'amount' => 'r.amount_cents',
            'executedAt' => 'r.executed_at',
            default => 'r.created_at',
        };

        return PanelSql::page($base, $page, $column, $descending, 'r.id', static function (Builder $query): void {
            $query->select([
                'r.id', 'r.booking_id', 'b.folio', 'd.full_name as diner_name', 'a.display_name as ally_name', 'r.payment_id', 'r.amount_cents',
                'r.ally_charge_cents', 'r.reason', 'r.status', 'r.cancelled_by', 'r.gateway_fee_borne_by', 'r.created_at', 'r.executed_at',
                'e.full_name as executed_by_name',
            ]);
        }, static fn (object $row): AdminRefundRow => new AdminRefundRow(
            id: (string) $row->id,
            bookingId: (string) $row->booking_id,
            folio: (string) $row->folio,
            dinerName: (string) $row->diner_name,
            allyName: (string) $row->ally_name,
            paymentId: PanelSql::stringOrNull($row->payment_id),
            amount: Money::fromCents((int) $row->amount_cents),
            allyCharge: Money::fromCents((int) $row->ally_charge_cents),
            reason: (string) $row->reason,
            status: RefundStatus::from((string) $row->status),
            cancelledBy: PanelSql::stringOrNull($row->cancelled_by),
            gatewayFeeBorneBy: PanelSql::stringOrNull($row->gateway_fee_borne_by),
            createdAt: Sql::requireDate($row->created_at),
            executedAt: Sql::toDate($row->executed_at),
            executedByName: PanelSql::stringOrNull($row->executed_by_name),
        ));
    }

    public function payouts(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('payouts as p')
            ->join('ally_profiles as a', 'a.id', '=', 'p.ally_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.registered_by');
        if ($filters->allyId !== null) {
            $base->where('p.ally_id', $filters->allyId);
        }
        PanelSql::within($base, 'p.paid_at', $filters->range);
        if ($page->q !== null && $page->q !== '') {
            $pattern = PanelSql::like($page->q);
            $base->where(static fn (Builder $where): Builder => $where
                ->where('a.display_name', 'like', $pattern)
                ->orWhere('p.transfer_reference', 'like', $pattern)
                ->orWhereExists(static fn (Builder $exists): Builder => $exists->selectRaw('1')->from('payout_bookings as pbq')
                    ->join('bookings as bq', 'bq.id', '=', 'pbq.booking_id')
                    ->whereColumn('pbq.payout_id', 'p.id')
                    ->where('bq.folio', 'like', $pattern)));
        }

        [$sort, $descending] = AdminTable::Payouts->orderOf($page);
        $result = PanelSql::page($base, $page, $sort === 'amount' ? 'p.amount_cents' : 'p.paid_at', $descending, 'p.id', static function (Builder $query): void {
            $query->select(['p.id', 'p.ally_id', 'a.display_name', 'p.amount_cents', 'p.paid_at', 'p.transfer_reference', 'u.full_name as registered_by_name', 'p.created_at']);
        }, static fn (object $row): AdminPayoutRow => new AdminPayoutRow(
            id: (string) $row->id,
            allyId: (string) $row->ally_id,
            allyName: (string) $row->display_name,
            amount: Money::fromCents((int) $row->amount_cents),
            paidAt: Sql::requireDate($row->paid_at),
            transferReference: (string) $row->transfer_reference,
            folios: [],
            registeredByName: PanelSql::stringOrNull($row->registered_by_name),
            createdAt: Sql::requireDate($row->created_at),
        ));

        $folios = $this->foliosOf(array_map(static fn (AdminPayoutRow $row): string => $row->id, $result->items));

        return new Page(array_map(static fn (AdminPayoutRow $row): AdminPayoutRow => new AdminPayoutRow(
            $row->id, $row->allyId, $row->allyName, $row->amount, $row->paidAt, $row->transferReference, $folios[$row->id] ?? [],
            $row->registeredByName, $row->createdAt,
        ), $result->items), $result->total, $result->page, $result->perPage);
    }

    public function claims(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('claims as c')
            ->join('bookings as b', 'b.id', '=', 'c.booking_id')
            ->join('users as u', 'u.id', '=', 'c.opened_by')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->leftJoin('users as rb', 'rb.id', '=', 'c.resolved_by');
        if ($filters->statuses !== []) {
            $base->whereIn('c.status', $filters->statuses);
        }
        if ($filters->claimType !== null) {
            $base->where('c.type', $filters->claimType);
        }
        PanelSql::search($base, $page->q, ['b.folio', 'c.description', 'u.full_name', 'a.display_name']);

        [$sort, $descending] = AdminTable::Claims->orderOf($page);

        return PanelSql::page($base, $page, $sort === 'resolvedAt' ? 'c.resolved_at' : 'c.created_at', $descending, 'c.id', static function (Builder $query): void {
            $query->select([
                'c.id', 'c.booking_id', 'b.folio', 'c.type', 'c.status', 'c.description', 'c.resolution', 'u.full_name as opened_by_name',
                'a.display_name as ally_name', 'c.evidence_paths', 'c.created_at', 'c.resolved_at', 'rb.full_name as resolved_by_name',
            ]);
        }, static fn (object $row): AdminClaimRow => new AdminClaimRow(
            id: (string) $row->id,
            bookingId: (string) $row->booking_id,
            folio: (string) $row->folio,
            type: ClaimType::from((string) $row->type),
            status: ClaimStatus::from((string) $row->status),
            description: (string) $row->description,
            resolution: PanelSql::stringOrNull($row->resolution),
            openedByName: (string) $row->opened_by_name,
            allyName: (string) $row->ally_name,
            evidencePaths: Sql::stringList($row->evidence_paths),
            createdAt: Sql::requireDate($row->created_at),
            resolvedAt: Sql::toDate($row->resolved_at),
            resolvedByName: PanelSql::stringOrNull($row->resolved_by_name),
        ));
    }

    public function reviews(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('reviews as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->join('ally_profiles as a', 'a.id', '=', 'r.ally_id')
            ->join('users as u', 'u.id', '=', 'r.reviewer_id');
        if ($filters->visible !== null) {
            $base->where('r.visible', $filters->visible);
        }
        if ($filters->rating !== null) {
            $base->where('r.rating', $filters->rating);
        }
        if ($filters->allyId !== null) {
            $base->where('r.ally_id', $filters->allyId);
        }
        PanelSql::search($base, $page->q, ['r.comment', 'a.display_name', 'u.full_name']);

        [$sort, $descending] = AdminTable::Reviews->orderOf($page);

        return PanelSql::page($base, $page, $sort === 'rating' ? 'r.rating' : 'r.created_at', $descending, 'r.id', static function (Builder $query): void {
            $query->select(['r.id', 'r.booking_id', 'b.folio', 'r.ally_id', 'a.display_name', 'u.full_name', 'r.rating', 'r.comment', 'r.visible', 'r.created_at']);
        }, static fn (object $row): AdminReviewRow => new AdminReviewRow(
            id: (string) $row->id,
            bookingId: (string) $row->booking_id,
            folio: (string) $row->folio,
            allyId: (string) $row->ally_id,
            allyName: (string) $row->display_name,
            reviewerName: (string) $row->full_name,
            rating: (int) $row->rating,
            comment: PanelSql::stringOrNull($row->comment),
            visible: (bool) $row->visible,
            createdAt: Sql::requireDate($row->created_at),
        ));
    }

    public function audit(TableFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('audit_log as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id');
        if ($filters->action !== null && str_ends_with($filters->action, '.')) {
            $base->where('l.action', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters->action).'%');
        } elseif ($filters->action !== null) {
            $base->where('l.action', $filters->action);
        }
        if ($filters->entity !== null) {
            $base->where('l.entity', $filters->entity);
        }
        if ($filters->actorId !== null) {
            $base->where('l.actor_id', $filters->actorId);
        }
        PanelSql::within($base, 'l.created_at', $filters->range);
        PanelSql::search($base, $page->q, ['l.action', 'l.entity_id', 'u.full_name']);

        [, $descending] = AdminTable::Audit->orderOf($page);

        return PanelSql::page($base, $page, 'l.created_at', $descending, 'l.id', static function (Builder $query): void {
            $query->select(['l.id', 'l.actor_id', 'u.full_name', 'u.role', 'l.action', 'l.entity', 'l.entity_id', 'l.detail', 'l.created_at']);
        }, static fn (object $row): AuditRow => new AuditRow(
            id: (int) $row->id,
            actor: PanelSql::person($row->actor_id, $row->full_name, $row->role),
            action: (string) $row->action,
            entity: (string) $row->entity,
            entityId: PanelSql::stringOrNull($row->entity_id),
            detail: Sql::map($row->detail) ?? [],
            createdAt: Sql::requireDate($row->created_at),
        ));
    }

    // ---- Línea de tiempo -------------------------------------------------------------------------

    public function timeline(string $reference): ?BookingTimeline
    {
        $query = $this->db->table('bookings as b')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('users as au', 'au.id', '=', 'a.user_id')
            ->select([
                'b.*', 'd.full_name as diner_name', 'd.role as diner_role', 'a.user_id as ally_user_id', 'au.full_name as ally_user_name',
                'au.role as ally_user_role',
            ]);
        if (preg_match(self::UUID, $reference) === 1) {
            $query->where('b.id', strtolower($reference));
        } else {
            $query->where('b.folio', $reference);
        }
        $booking = $query->first();
        if ($booking === null) {
            return null;
        }

        $bookingId = (string) $booking->id;
        $folio = (string) $booking->folio;
        $status = BookingStatus::from((string) $booking->status);
        $diner = PanelSql::person($booking->diner_id, $booking->diner_name, $booking->diner_role);
        $allyUser = PanelSql::person($booking->ally_user_id, $booking->ally_user_name, $booking->ally_user_role);

        $events = [new TimelineEvent(Sql::requireDate($booking->created_at), 'booking.requested', $diner, [
            'guests' => (int) $booking->guests,
            'total' => (int) $booking->total_cents,
        ])];
        $add = static function (array &$events, mixed $at, string $kind, mixed $actor = null, array $detail = []): void {
            $date = Sql::toDate($at);
            if ($date !== null) {
                $events[] = new TimelineEvent($date, $kind, $actor, $detail);
            }
        };
        $add($events, $booking->accepted_at, 'booking.accepted', $allyUser);
        if ($status === BookingStatus::Rejected) {
            $add($events, $booking->updated_at, 'booking.rejected', $allyUser, ['reason' => PanelSql::stringOrNull($booking->rejection_reason)]);
        }
        if ($status === BookingStatus::Expired) {
            $add($events, $booking->updated_at, 'booking.expired');
        }
        $add($events, $booking->paid_at, 'booking.paid');
        $add($events, $booking->completed_at, 'booking.completed');
        $add($events, $booking->settled_at, 'booking.settled');
        $add($events, $booking->cancelled_at, 'booking.cancelled', null, ['cancelledBy' => PanelSql::stringOrNull($booking->cancelled_by)]);

        foreach ($this->db->table('payments')->where('booking_id', $bookingId)->orderBy('created_at')->orderBy('id')->get() as $payment) {
            $add($events, $payment->created_at, 'payment', null, [
                'paymentId' => (string) $payment->id,
                'providerPaymentId' => (string) $payment->provider_payment_id,
                'status' => (string) $payment->status,
                'amount' => (int) $payment->amount_cents,
                'anomaly' => PanelSql::stringOrNull($payment->anomaly),
            ]);
        }

        foreach ($this->db->table('refunds as r')->leftJoin('users as e', 'e.id', '=', 'r.executed_by')
            ->select(['r.*', 'e.full_name as executor_name', 'e.role as executor_role'])
            ->where('r.booking_id', $bookingId)->orderBy('r.created_at')->orderBy('r.id')->get() as $refund) {
            $detail = [
                'refundId' => (string) $refund->id,
                'amount' => (int) $refund->amount_cents,
                'allyCharge' => (int) $refund->ally_charge_cents,
                'reason' => (string) $refund->reason,
                'status' => (string) $refund->status,
            ];
            $add($events, $refund->created_at, 'refund.created', null, $detail);
            $add($events, $refund->executed_at, 'refund.executed', PanelSql::person($refund->executed_by, $refund->executor_name, $refund->executor_role), $detail);
        }

        $claimIds = [];
        foreach ($this->db->table('claims as c')
            ->join('users as o', 'o.id', '=', 'c.opened_by')
            ->leftJoin('users as rs', 'rs.id', '=', 'c.resolved_by')
            ->select(['c.*', 'o.full_name as opener_name', 'o.role as opener_role', 'rs.full_name as resolver_name', 'rs.role as resolver_role'])
            ->where('c.booking_id', $bookingId)->orderBy('c.created_at')->orderBy('c.id')->get() as $claim) {
            $claimIds[] = (string) $claim->id;
            $add($events, $claim->created_at, 'claim.opened', PanelSql::person($claim->opened_by, $claim->opener_name, $claim->opener_role), [
                'claimId' => (string) $claim->id,
                'type' => (string) $claim->type,
                'description' => (string) $claim->description,
            ]);
            $add($events, $claim->resolved_at, 'claim.resolved', PanelSql::person($claim->resolved_by, $claim->resolver_name, $claim->resolver_role), [
                'claimId' => (string) $claim->id,
                'type' => (string) $claim->type,
                'resolution' => PanelSql::stringOrNull($claim->resolution),
            ]);
        }

        $reviewIds = [];
        foreach ($this->db->table('reviews as r')->join('users as u', 'u.id', '=', 'r.reviewer_id')
            ->select(['r.*', 'u.full_name as reviewer_name', 'u.role as reviewer_role'])
            ->where('r.booking_id', $bookingId)->get() as $review) {
            $reviewIds[] = (string) $review->id;
            $add($events, $review->created_at, 'review', PanelSql::person($review->reviewer_id, $review->reviewer_name, $review->reviewer_role), [
                'reviewId' => (string) $review->id,
                'rating' => (int) $review->rating,
                'comment' => PanelSql::stringOrNull($review->comment),
                'visible' => (bool) $review->visible,
            ]);
        }

        foreach ($this->db->table('payout_bookings as pb')
            ->join('payouts as p', 'p.id', '=', 'pb.payout_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.registered_by')
            ->select(['p.id', 'p.amount_cents', 'p.paid_at', 'p.transfer_reference', 'p.registered_by', 'u.full_name', 'u.role'])
            ->where('pb.booking_id', $bookingId)->get() as $payout) {
            $add($events, $payout->paid_at, 'payout', PanelSql::person($payout->registered_by, $payout->full_name, $payout->role), [
                'payoutId' => (string) $payout->id,
                'amount' => (int) $payout->amount_cents,
                'transferReference' => (string) $payout->transfer_reference,
            ]);
        }

        $audit = $this->db->table('audit_log as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id')
            ->select(['l.*', 'u.full_name', 'u.role'])
            ->where(static function (Builder $where) use ($bookingId, $folio, $claimIds, $reviewIds): void {
                $where->where(static fn (Builder $q): Builder => $q->where('l.entity', 'booking')->whereIn('l.entity_id', [$folio, $bookingId]));
                if ($claimIds !== []) {
                    $where->orWhere(static fn (Builder $q): Builder => $q->where('l.entity', 'claim')->whereIn('l.entity_id', $claimIds));
                }
                if ($reviewIds !== []) {
                    $where->orWhere(static fn (Builder $q): Builder => $q->where('l.entity', 'review')->whereIn('l.entity_id', $reviewIds));
                }
            })
            ->orderBy('l.created_at')->orderBy('l.id')->get();
        foreach ($audit as $entry) {
            $add($events, $entry->created_at, 'audit', PanelSql::person($entry->actor_id, $entry->full_name, $entry->role), [
                'action' => (string) $entry->action,
                ...(Sql::map($entry->detail) ?? []),
            ]);
        }

        // Orden cronológico; `usort` es estable, así que ante un empate se respeta el orden en que se agregaron.
        usort($events, static fn (TimelineEvent $a, TimelineEvent $b): int => $a->at <=> $b->at);

        return new BookingTimeline($bookingId, $folio, $status, $events);
    }

    // ---- Operación del día del evento --------------------------------------------------------------

    public function unconfirmedAttendance(DateTimeImmutable $startsUntil, DateTimeImmutable $endsAfter): array
    {
        // Usa el índice `(status, ends_at)`: las confirmadas que aún no terminan son pocas.
        $rows = $this->db->table('bookings as b')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('users as au', 'au.id', '=', 'a.user_id')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->select([
                'b.id', 'b.folio', 'b.starts_at', 'b.ends_at', 'a.id as ally_id', 'a.display_name',
                'au.email as ally_email', 'au.phone as ally_phone', 'd.full_name as diner_name',
            ])
            ->where('b.status', BookingStatus::Confirmed->value)
            ->whereNull('b.attendance_confirmed_at')
            ->where('b.ends_at', '>', Sql::dateTime($endsAfter))
            ->where('b.starts_at', '<=', Sql::dateTime($startsUntil))
            ->orderBy('b.starts_at')
            ->orderBy('b.id')
            ->get();

        $bookings = [];
        foreach ($rows as $row) {
            $bookings[] = new UnconfirmedAttendance(
                bookingId: (string) $row->id,
                folio: (string) $row->folio,
                allyId: (string) $row->ally_id,
                allyName: (string) $row->display_name,
                allyEmail: (string) $row->ally_email,
                allyPhone: (string) $row->ally_phone,
                dinerName: (string) $row->diner_name,
                startsAt: Sql::requireDate($row->starts_at),
                endsAt: Sql::requireDate($row->ends_at),
            );
        }

        return $bookings;
    }

    /**
     * Folios de cada liquidación, por fin del servicio.
     *
     * @param  list<string>  $payoutIds
     * @return array<string, list<string>>
     */
    private function foliosOf(array $payoutIds): array
    {
        if ($payoutIds === []) {
            return [];
        }
        $folios = [];
        foreach ($this->db->table('payout_bookings as pb')
            ->join('bookings as b', 'b.id', '=', 'pb.booking_id')
            ->select(['pb.payout_id', 'b.folio'])
            ->whereIn('pb.payout_id', $payoutIds)
            ->orderBy('b.ends_at')
            ->orderBy('b.folio')
            ->get() as $link) {
            $folios[(string) $link->payout_id][] = (string) $link->folio;
        }

        return $folios;
    }
}
