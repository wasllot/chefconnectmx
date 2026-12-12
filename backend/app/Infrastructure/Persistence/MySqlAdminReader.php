<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\ClaimStatus;
use App\Application\ReadModels\AdminCounts;
use App\Application\ReadModels\AdminReader;
use App\Application\ReadModels\AllyAdminRow;
use App\Application\ReadModels\AllyApplicationDocumentView;
use App\Application\ReadModels\AllyApplicationView;
use App\Application\ReadModels\ClaimView;
use App\Application\ReadModels\DuePayoutBooking;
use App\Application\ReadModels\DuePayoutGroup;
use App\Application\ReadModels\PaymentAnomalyView;
use App\Application\ReadModels\PayoutRow;
use App\Application\ReadModels\RefundView;
use App\Application\ReadModels\ReviewRow;
use App\Application\ReadModels\StoredDocument;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\ClaimType;
use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\SensitiveDataCipher;
use App\Infrastructure\Persistence\Support\Sql;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Lado de lectura del panel de administración. CURP, RFC y CLABE se descifran aquí (si una no se puede descifrar sale como
 * `null` y queda registrado el error).
 */
final class MySqlAdminReader implements AdminReader
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly SensitiveDataCipher $cipher,
    ) {}

    public function counts(DateTimeImmutable $now, int $payoutDelayHours): AdminCounts
    {
        return new AdminCounts(
            pendingApplications: $this->db->table('ally_profiles')->where('status', AllyStatus::Pending->value)->count(),
            pendingRefunds: $this->db->table('refunds')->where('status', 'pending')->count(),
            openClaims: $this->db->table('claims')->where('status', ClaimStatus::Open->value)->count(),
            paymentAnomalies: $this->anomalyQuery()->count(),
            duePayoutBookings: $this->dueBookingsQuery($now, $payoutDelayHours)->count(),
        );
    }

    public function listApplications(array $statuses): array
    {
        if ($statuses === []) {
            return [];
        }
        $rows = $this->db->table('ally_profiles as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('ally_private_details as p', 'p.ally_id', '=', 'a.id')
            ->select([
                'a.id', 'a.display_name', 'a.type', 'a.status', 'a.experience_years', 'a.languages', 'a.review_note',
                'a.created_at', 'u.full_name', 'u.email', 'u.phone', 'p.curp', 'p.rfc',
            ])
            ->whereIn('a.status', array_values(array_unique(array_map(static fn (AllyStatus $s): string => $s->value, $statuses))))
            ->orderBy('a.created_at')
            ->orderBy('a.id')
            ->get();
        if ($rows->isEmpty()) {
            return [];
        }

        /** @var array<string, list<AllyApplicationDocumentView>> $documents */
        $documents = [];
        foreach ($this->db->table('ally_documents')
            ->select(['id', 'ally_id', 'type', 'file_name'])
            ->whereIn('ally_id', $rows->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all())
            ->orderBy('created_at')
            ->orderBy('id')
            ->get() as $doc) {
            $documents[(string) $doc->ally_id][] = new AllyApplicationDocumentView(
                id: (string) $doc->id,
                type: AllyDocumentType::from((string) $doc->type),
                fileName: self::stringOrNull($doc->file_name),
            );
        }

        $applications = [];
        foreach ($rows as $row) {
            $allyId = (string) $row->id;
            $applications[] = new AllyApplicationView(
                allyId: $allyId,
                displayName: (string) $row->display_name,
                type: AllyType::from((string) $row->type),
                status: AllyStatus::from((string) $row->status),
                experienceYears: (int) $row->experience_years,
                languages: Sql::stringList($row->languages),
                applicantName: (string) $row->full_name,
                applicantEmail: (string) $row->email,
                applicantPhone: (string) $row->phone,
                curp: $this->cipher->decrypt($row->curp, 'curp', ['allyId' => $allyId]),
                rfc: $this->cipher->decrypt($row->rfc, 'rfc', ['allyId' => $allyId]),
                reviewNote: self::stringOrNull($row->review_note),
                createdAt: Sql::requireDate($row->created_at),
                documents: $documents[$allyId] ?? [],
            );
        }

        return $applications;
    }

    public function listAllies(): array
    {
        $warnings = $this->db->table('ally_warnings as w')
            ->selectRaw('COUNT(*)')
            ->whereColumn('w.ally_id', 'a.id');

        $rows = $this->db->table('ally_profiles as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->select(['a.id', 'a.display_name', 'a.slug', 'a.type', 'a.status', 'a.published_at', 'u.email'])
            ->selectSub($warnings, 'warnings')
            ->where('a.status', '<>', AllyStatus::Pending->value)
            ->orderBy('a.display_name')
            ->orderBy('a.id')
            ->get();

        $allies = [];
        foreach ($rows as $row) {
            $allies[] = new AllyAdminRow(
                allyId: (string) $row->id,
                displayName: (string) $row->display_name,
                slug: (string) $row->slug,
                type: AllyType::from((string) $row->type),
                status: AllyStatus::from((string) $row->status),
                published: $row->published_at !== null,
                email: (string) $row->email,
                warnings: (int) $row->warnings,
            );
        }

        return $allies;
    }

    public function listPendingRefunds(): array
    {
        $rows = $this->db->table('refunds as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->select(['r.id', 'r.booking_id', 'b.folio', 'd.full_name', 'r.amount_cents', 'r.ally_charge_cents', 'r.reason', 'r.created_at'])
            ->where('r.status', 'pending')
            ->orderBy('r.created_at')
            ->orderBy('r.id')
            ->get();

        $refunds = [];
        foreach ($rows as $row) {
            $refunds[] = new RefundView(
                id: (string) $row->id,
                bookingId: (string) $row->booking_id,
                folio: (string) $row->folio,
                dinerName: (string) $row->full_name,
                amount: Money::fromCents((int) $row->amount_cents),
                allyCharge: Money::fromCents((int) $row->ally_charge_cents),
                reason: (string) $row->reason,
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $refunds;
    }

    public function listPaymentAnomalies(): array
    {
        $rows = $this->anomalyQuery()
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->select([
                'p.id', 'p.booking_id', 'b.folio', 'p.anomaly', 'p.provider_payment_id', 'p.amount_cents', 'b.total_cents',
                'd.full_name', 'p.created_at',
            ])
            ->orderBy('p.created_at')
            ->orderBy('p.id')
            ->get();

        $anomalies = [];
        foreach ($rows as $row) {
            $anomalies[] = new PaymentAnomalyView(
                paymentId: (string) $row->id,
                bookingId: (string) $row->booking_id,
                folio: (string) $row->folio,
                anomaly: PaymentAnomaly::from((string) $row->anomaly),
                providerPaymentId: (string) $row->provider_payment_id,
                amount: Money::fromCents((int) $row->amount_cents),
                bookingTotal: Money::fromCents((int) $row->total_cents),
                dinerName: (string) $row->full_name,
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $anomalies;
    }

    public function listClaims(ClaimStatus $status): array
    {
        $direction = $status === ClaimStatus::Open ? 'asc' : 'desc';
        $rows = $this->db->table('claims as c')
            ->join('bookings as b', 'b.id', '=', 'c.booking_id')
            ->join('users as u', 'u.id', '=', 'c.opened_by')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->select([
                'c.id', 'c.booking_id', 'b.folio', 'c.type', 'c.description', 'c.status', 'c.resolution', 'c.evidence_paths',
                'c.created_at', 'u.full_name', 'a.display_name',
            ])
            ->where('c.status', $status->value)
            ->orderBy('c.created_at', $direction)
            ->orderBy('c.id', $direction)
            ->limit(100)
            ->get();

        $claims = [];
        foreach ($rows as $row) {
            $claims[] = new ClaimView(
                id: (string) $row->id,
                bookingId: (string) $row->booking_id,
                folio: (string) $row->folio,
                type: ClaimType::from((string) $row->type),
                description: (string) $row->description,
                status: ClaimStatus::from((string) $row->status),
                resolution: self::stringOrNull($row->resolution),
                openedByName: (string) $row->full_name,
                allyName: (string) $row->display_name,
                evidencePaths: Sql::stringList($row->evidence_paths),
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $claims;
    }

    public function listDuePayouts(DateTimeImmutable $now, int $payoutDelayHours): array
    {
        $rows = $this->dueBookingsQuery($now, $payoutDelayHours)
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->leftJoin('ally_private_details as p', 'p.ally_id', '=', 'a.id')
            ->select(['b.id', 'b.folio', 'b.ends_at', 'b.ally_payout_cents', 'a.id as ally_id', 'a.display_name', 'p.clabe'])
            ->orderBy('b.ends_at')
            ->orderBy('b.folio')
            ->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $allyIds = array_values(array_unique($rows->pluck('ally_id')->map(static fn (mixed $id): string => (string) $id)->all()));
        // Cargos al aliado (comisión de pasarela por cancelar) aún no descontados en ninguna liquidación.
        $charges = $this->db->table('refunds as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->whereIn('b.ally_id', $allyIds)
            ->where('r.ally_charge_cents', '>', 0)
            ->whereNull('r.ally_charge_payout_id')
            ->groupBy('b.ally_id')
            ->selectRaw('b.ally_id as ally_id, COALESCE(SUM(r.ally_charge_cents), 0) as total')
            ->pluck('total', 'ally_id')
            ->all();

        /** @var array<string, array{name: string, clabe: ?string, gross: Money, bookings: list<DuePayoutBooking>}> $groups */
        $groups = [];
        foreach ($rows as $row) {
            $allyId = (string) $row->ally_id;
            $payout = Money::fromCents((int) $row->ally_payout_cents);
            $groups[$allyId] ??= [
                'name' => (string) $row->display_name,
                'clabe' => $this->cipher->decrypt($row->clabe, 'clabe', ['allyId' => $allyId]),
                'gross' => Money::zero(),
                'bookings' => [],
            ];
            $groups[$allyId]['gross'] = $groups[$allyId]['gross']->add($payout);
            $groups[$allyId]['bookings'][] = new DuePayoutBooking(
                bookingId: (string) $row->id,
                folio: (string) $row->folio,
                endedAt: Sql::requireDate($row->ends_at),
                allyPayout: $payout,
            );
        }

        $result = [];
        foreach ($groups as $allyId => $group) {
            $result[] = new DuePayoutGroup(
                allyId: (string) $allyId,
                allyName: $group['name'],
                clabe: $group['clabe'],
                gross: $group['gross'],
                pendingCharges: Money::fromCents((int) ($charges[$allyId] ?? 0)),
                bookings: $group['bookings'],
            );
        }

        return $result;
    }

    public function listPayouts(int $limit): array
    {
        $rows = $this->db->table('payouts as p')
            ->join('ally_profiles as a', 'a.id', '=', 'p.ally_id')
            ->select(['p.id', 'a.display_name', 'p.amount_cents', 'p.paid_at', 'p.transfer_reference'])
            ->orderBy('p.paid_at', 'desc')
            ->orderBy('p.id', 'desc')
            ->limit($limit)
            ->get();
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
            $payouts[] = new PayoutRow(
                id: $id,
                allyName: (string) $row->display_name,
                amount: Money::fromCents((int) $row->amount_cents),
                paidAt: Sql::requireDate($row->paid_at),
                transferReference: (string) $row->transfer_reference,
                folios: $folios[$id] ?? [],
            );
        }

        return $payouts;
    }

    public function listReviews(int $limit): array
    {
        $rows = $this->db->table('reviews as r')
            ->join('users as u', 'u.id', '=', 'r.reviewer_id')
            ->join('ally_profiles as a', 'a.id', '=', 'r.ally_id')
            ->select(['r.id', 'a.display_name', 'u.full_name', 'r.rating', 'r.comment', 'r.visible', 'r.created_at'])
            ->orderBy('r.created_at', 'desc')
            ->orderBy('r.id', 'desc')
            ->limit($limit)
            ->get();

        $reviews = [];
        foreach ($rows as $row) {
            $reviews[] = new ReviewRow(
                id: (string) $row->id,
                allyName: (string) $row->display_name,
                reviewerName: (string) $row->full_name,
                rating: (int) $row->rating,
                comment: self::stringOrNull($row->comment),
                visible: (bool) $row->visible,
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $reviews;
    }

    public function findDocument(string $id): ?StoredDocument
    {
        $row = $this->db->table('ally_documents')
            ->select(['id', 'ally_id', 'storage_path', 'file_name'])
            ->where('id', $id)
            ->first();

        return $row === null ? null : new StoredDocument(
            id: (string) $row->id,
            allyId: (string) $row->ally_id,
            path: (string) $row->storage_path,
            fileName: self::stringOrNull($row->file_name),
        );
    }

    /** Pagos con anomalía que aún no tienen un reembolso en curso (uno `failed` no cuenta). */
    private function anomalyQuery(): Builder
    {
        return $this->db->table('payments as p')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->whereNotNull('p.anomaly')
            ->whereNotExists(static fn (Builder $refunds): Builder => $refunds
                ->selectRaw('1')
                ->from('refunds as r')
                ->whereColumn('r.payment_id', 'p.id')
                ->where('r.status', '<>', 'failed'));
    }

    /**
     * Reservas concluidas cuyo servicio terminó hace `$payoutDelayHours` o más, sin reclamación abierta y sin contracargo en curso
     * (M-04). Las retenciones por CLABE (M-06) son por aliado: se muestran aparte (`GET /admin/payout-holds`) y `RegisterPayout`
     * las rechaza.
     */
    private function dueBookingsQuery(DateTimeImmutable $now, int $payoutDelayHours): Builder
    {
        // En UTC, restar horas es tiempo transcurrido exacto (sin saltos de horario de verano) y conserva los milisegundos.
        $cutoff = $now->setTimezone(new DateTimeZone('UTC'))->sub(new DateInterval("PT{$payoutDelayHours}H"));

        return $this->db->table('bookings as b')
            ->where('b.status', BookingStatus::Completed->value)
            ->where('b.ends_at', '<=', Sql::dateTime($cutoff))
            ->whereNotExists(static fn (Builder $claims): Builder => $claims
                ->selectRaw('1')
                ->from('claims as c')
                ->whereColumn('c.booking_id', 'b.id')
                ->where('c.status', ClaimStatus::Open->value))
            ->whereNotExists(static fn (Builder $disputes): Builder => $disputes
                ->selectRaw('1')
                ->from('disputes as d')
                ->whereColumn('d.booking_id', 'b.id')
                ->whereIn('d.status', ['open', 'submitted']));
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
