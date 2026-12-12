<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Panels;

use App\Application\Ports\ClaimStatus;
use App\Application\ReadModels\Panels\AllyBookingItem;
use App\Application\ReadModels\Panels\AllyCharge;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\AllyPayoutRow;
use App\Application\ReadModels\Panels\AllyReviewRow;
use App\Application\ReadModels\Panels\AllySummary;
use App\Application\ReadModels\Panels\BookingDish;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\EarningBooking;
use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Panels\ReviewSummary;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\BookingRowMapper;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use stdClass;

/** Lado de lectura del panel del aliado (F4) con el query builder. Solo lee. */
final class MySqlAllyPanelReader implements AllyPanelReader
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function findByUserId(string $userId): ?AllySummary
    {
        return $this->summary($this->profiles()->where('user_id', $userId)->first());
    }

    public function findById(string $allyId): ?AllySummary
    {
        return $this->summary($this->profiles()->where('id', $allyId)->first());
    }

    public function bookings(string $allyId, array $statuses, ?DateTimeImmutable $endsAfter = null, ?DateTimeImmutable $startsBefore = null): array
    {
        if ($statuses === []) {
            return [];
        }
        $query = $this->itemQuery($allyId)
            ->whereIn('b.status', array_map(static fn (BookingStatus $status): string => $status->value, $statuses));
        if ($endsAfter !== null) {
            $query->where('b.ends_at', '>', Sql::dateTime($endsAfter));
        }
        if ($startsBefore !== null) {
            $query->where('b.starts_at', '<', Sql::dateTime($startsBefore));
        }

        return $this->items($query->orderBy('b.starts_at')->orderBy('b.folio')->get());
    }

    public function bookingHistory(string $allyId, array $excluding, int $limit): array
    {
        $query = $this->itemQuery($allyId);
        if ($excluding !== []) {
            $query->whereNotIn('b.id', $excluding);
        }

        return $this->items($query->orderBy('b.starts_at', 'desc')->orderBy('b.folio', 'desc')->limit($limit)->get());
    }

    /** Reservas del aliado con lo que la tarjeta del panel necesita (comensal, paquete y zona). */
    private function itemQuery(string $allyId): Builder
    {
        return $this->db->table('bookings as b')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->join('packages as p', 'p.id', '=', 'b.package_id')
            ->join('zones as z', 'z.id', '=', 'b.zone_id')
            ->select([
                'b.id', 'b.folio', 'b.status', 'b.starts_at', 'b.ends_at', 'b.guests', 'b.address', 'b.total_cents', 'b.ally_payout_cents',
                'b.dietary_restrictions', 'b.sensitive_data_consent_at', 'b.acceptance_deadline', 'b.payment_deadline',
                'b.notes', 'b.rejection_reason', 'b.allergens', 'b.allergy_severity', 'b.allergies_confirmed_at',
                'b.attendance_confirmed_at', 'b.on_the_way_at', 'b.started_at', 'b.finished_at',
                'd.full_name as diner_name', 'd.locale as diner_locale', 'p.name_es', 'p.name_en', 'z.name as zone_name',
            ])
            ->where('b.ally_id', $allyId);
    }

    /**
     * Filas → tarjetas del panel, con los platillos elegidos de todas en una sola consulta.
     *
     * @param  iterable<stdClass>  $rows
     * @return list<AllyBookingItem>
     */
    private function items(iterable $rows): array
    {
        $list = [];
        foreach ($rows as $row) {
            $list[] = $row;
        }
        $dishes = $this->dishesOf(array_map(static fn (stdClass $row): string => (string) $row->id, $list));

        $items = [];
        foreach ($list as $row) {
            // RF-08: la restricción alimentaria y los alérgenos solo llegan al aliado si el comensal consintió compartirlos.
            $consented = $row->sensitive_data_consent_at !== null;
            $items[] = new AllyBookingItem(
                bookingId: (string) $row->id,
                folio: (string) $row->folio,
                status: BookingStatus::from((string) $row->status),
                startsAt: Sql::requireDate($row->starts_at),
                endsAt: Sql::requireDate($row->ends_at),
                guests: (int) $row->guests,
                packageName: new LocalizedText((string) $row->name_es, (string) $row->name_en),
                dinerName: (string) $row->diner_name,
                zoneName: (string) $row->zone_name,
                address: (string) $row->address,
                total: Money::fromCents((int) $row->total_cents),
                allyPayout: Money::fromCents((int) $row->ally_payout_cents),
                dietaryRestrictions: $consented ? PanelSql::stringOrNull($row->dietary_restrictions) : null,
                acceptanceDeadline: Sql::requireDate($row->acceptance_deadline),
                paymentDeadline: Sql::toDate($row->payment_deadline),
                dinerLocale: Locale::tryFrom((string) $row->diner_locale) ?? Locale::default(),
                notes: PanelSql::stringOrNull($row->notes),
                dishes: $dishes[(string) $row->id] ?? [],
                allergens: $consented ? BookingRowMapper::allergens($row->allergens) : [],
                allergySeverity: $consented ? (AllergySeverity::tryFrom((string) $row->allergy_severity) ?? AllergySeverity::None) : AllergySeverity::None,
                allergiesConfirmedAt: Sql::toDate($row->allergies_confirmed_at),
                attendanceConfirmedAt: Sql::toDate($row->attendance_confirmed_at),
                onTheWayAt: Sql::toDate($row->on_the_way_at),
                startedAt: Sql::toDate($row->started_at),
                finishedAt: Sql::toDate($row->finished_at),
                rejectionReason: PanelSql::stringOrNull($row->rejection_reason),
            );
        }

        return $items;
    }

    /**
     * Platillos elegidos de varias reservas, agrupados por reserva y en el orden del paquete (tiempo y nombre).
     *
     * @param  list<string>  $bookingIds
     * @return array<string, list<BookingDish>>
     */
    private function dishesOf(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }
        $rows = $this->db->table('booking_selections as s')
            ->join('package_courses as c', 'c.id', '=', 's.course_id')
            ->join('dishes as d', 'd.id', '=', 's.dish_id')
            ->select(['s.booking_id', 'c.name_es as course_es', 'c.name_en as course_en', 'd.name_es as dish_es', 'd.name_en as dish_en'])
            ->whereIn('s.booking_id', array_values(array_unique($bookingIds)))
            ->orderBy('s.booking_id')
            ->orderBy('c.position')
            ->orderBy('d.name_es')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row->booking_id][] = new BookingDish(
                courseName: new LocalizedText((string) $row->course_es, (string) $row->course_en),
                dishName: new LocalizedText((string) $row->dish_es, (string) $row->dish_en),
            );
        }

        return $grouped;
    }

    public function paidBookings(string $allyId, ?DateRange $range = null): array
    {
        $query = $this->db->table('bookings as b')
            ->join('packages as p', 'p.id', '=', 'b.package_id')
            ->leftJoin('payout_bookings as pb', 'pb.booking_id', '=', 'b.id')
            ->leftJoin('payouts as po', 'po.id', '=', 'pb.payout_id')
            ->select([
                'b.id', 'b.folio', 'b.status', 'b.starts_at', 'b.ends_at', 'b.guests', 'b.total_cents', 'b.commission_cents',
                'b.ally_payout_cents', 'p.name_es', 'p.name_en', 'po.id as payout_id', 'po.paid_at as payout_paid_at',
            ])
            // Pago en revisión: reclamación abierta o contracargo en curso (F5, M-04).
            ->selectRaw("(EXISTS(SELECT 1 FROM claims c WHERE c.booking_id = b.id AND c.status = ?) OR EXISTS(SELECT 1 FROM disputes d WHERE d.booking_id = b.id AND d.status IN ('open', 'submitted'))) as has_open_claim", [ClaimStatus::Open->value])
            ->where('b.ally_id', $allyId)
            ->whereIn('b.status', [BookingStatus::Confirmed->value, BookingStatus::Completed->value, BookingStatus::Settled->value]);
        PanelSql::within($query, 'b.starts_at', $range);

        $items = [];
        foreach ($query->orderBy('b.starts_at', 'desc')->orderBy('b.folio', 'desc')->get() as $row) {
            $items[] = new EarningBooking(
                bookingId: (string) $row->id,
                folio: (string) $row->folio,
                status: BookingStatus::from((string) $row->status),
                startsAt: Sql::requireDate($row->starts_at),
                endsAt: Sql::requireDate($row->ends_at),
                packageName: new LocalizedText((string) $row->name_es, (string) $row->name_en),
                guests: (int) $row->guests,
                total: Money::fromCents((int) $row->total_cents),
                commission: Money::fromCents((int) $row->commission_cents),
                allyPayout: Money::fromCents((int) $row->ally_payout_cents),
                hasOpenClaim: (bool) $row->has_open_claim,
                payoutId: PanelSql::stringOrNull($row->payout_id),
                payoutPaidAt: Sql::toDate($row->payout_paid_at),
            );
        }

        return $items;
    }

    public function charges(string $allyId): array
    {
        $charges = [];
        foreach ($this->db->table('refunds as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->select(['r.id', 'b.folio', 'r.ally_charge_cents', 'r.ally_charge_payout_id', 'r.created_at'])
            ->where('b.ally_id', $allyId)
            ->where('r.ally_charge_cents', '>', 0)
            ->orderBy('r.created_at', 'desc')
            ->orderBy('r.id', 'desc')
            ->get() as $row) {
            $charges[] = new AllyCharge(
                refundId: (string) $row->id,
                folio: (string) $row->folio,
                amount: Money::fromCents((int) $row->ally_charge_cents),
                createdAt: Sql::requireDate($row->created_at),
                settled: $row->ally_charge_payout_id !== null,
            );
        }

        return $charges;
    }

    public function payouts(string $allyId, ?DateRange $range = null): array
    {
        $query = $this->db->table('payouts as p')
            ->select(['p.id', 'p.amount_cents', 'p.paid_at', 'p.transfer_reference'])
            ->where('p.ally_id', $allyId);
        PanelSql::within($query, 'p.paid_at', $range);
        $rows = $query->orderBy('p.paid_at', 'desc')->orderBy('p.id', 'desc')->get();
        if ($rows->isEmpty()) {
            return [];
        }

        /** @var array<string, list<string>> $folios */
        $folios = [];
        foreach ($this->db->table('payout_bookings as pb')
            ->join('bookings as b', 'b.id', '=', 'pb.booking_id')
            ->select(['pb.payout_id', 'b.folio'])
            ->whereIn('pb.payout_id', $rows->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all())
            ->orderBy('b.ends_at')
            ->orderBy('b.folio')
            ->get() as $link) {
            $folios[(string) $link->payout_id][] = (string) $link->folio;
        }

        $payouts = [];
        foreach ($rows as $row) {
            $id = (string) $row->id;
            $payouts[] = new AllyPayoutRow(
                id: $id,
                amount: Money::fromCents((int) $row->amount_cents),
                paidAt: Sql::requireDate($row->paid_at),
                transferReference: (string) $row->transfer_reference,
                folios: $folios[$id] ?? [],
            );
        }

        return $payouts;
    }

    public function completedEarnings(string $allyId, DateRange $range): Money
    {
        $query = $this->db->table('bookings')->where('ally_id', $allyId)->whereNotNull('completed_at');
        PanelSql::within($query, 'completed_at', $range);

        return Money::fromCents((int) $query->sum('ally_payout_cents'));
    }

    public function reviews(string $allyId, ?int $rating, PageRequest $page): Page
    {
        $base = $this->db->table('reviews as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->join('users as u', 'u.id', '=', 'r.reviewer_id')
            ->where('r.ally_id', $allyId);
        if ($rating !== null) {
            $base->where('r.rating', $rating);
        }

        return PanelSql::page($base, $page, 'r.created_at', true, 'r.id', static function (Builder $query): void {
            $query->select(['r.id', 'b.folio', 'u.full_name', 'r.rating', 'r.comment', 'r.visible', 'r.created_at']);
        }, static fn (object $row): AllyReviewRow => new AllyReviewRow(
            id: (string) $row->id,
            folio: (string) $row->folio,
            reviewerName: (string) $row->full_name,
            rating: (int) $row->rating,
            comment: PanelSql::stringOrNull($row->comment),
            visible: (bool) $row->visible,
            createdAt: Sql::requireDate($row->created_at),
        ));
    }

    public function reviewSummary(string $allyId): ReviewSummary
    {
        $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($this->db->table('reviews')
            ->selectRaw('rating, COUNT(*) as n')
            ->where('ally_id', $allyId)
            ->where('visible', true)
            ->groupBy('rating')
            ->get() as $row) {
            $distribution[(int) $row->rating] = (int) $row->n;
        }
        $count = array_sum($distribution);
        $sum = 0;
        foreach ($distribution as $stars => $n) {
            $sum += $stars * $n;
        }

        return new ReviewSummary($count === 0 ? null : round($sum / $count, 2), $count, $distribution);
    }

    private function profiles(): Builder
    {
        return $this->db->table('ally_profiles')->select(['id', 'user_id', 'display_name', 'type', 'status', 'published_at']);
    }

    private function summary(?object $row): ?AllySummary
    {
        return $row === null ? null : new AllySummary(
            allyId: (string) $row->id,
            userId: (string) $row->user_id,
            displayName: (string) $row->display_name,
            type: AllyType::from((string) $row->type),
            status: AllyStatus::from((string) $row->status),
            publishedAt: Sql::toDate($row->published_at),
        );
    }
}
