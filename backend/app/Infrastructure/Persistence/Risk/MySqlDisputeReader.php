<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Risk;

use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Risk\DisputeBookingFacts;
use App\Application\ReadModels\Risk\DisputeEvidence;
use App\Application\ReadModels\Risk\DisputeFilters;
use App\Application\ReadModels\Risk\DisputeReader;
use App\Application\ReadModels\Risk\DisputeRow;
use App\Application\ReadModels\Risk\DisputeSummary;
use App\Application\ReadModels\Risk\EvidenceEvent;
use App\Domain\Risk\DisputeStatus;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Panels\PanelSql;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Contracargos para la administración (M-04) y su paquete de evidencia. Las columnas del check-in del aliado
 * (`on_the_way_at`, `started_at`, `finished_at`) y de alergias (`allergens`, `allergy_severity`, `allergies_confirmed_at`) las agrega
 * otra área: se leen si existen y, si no, salen en null.
 */
final class MySqlDisputeReader implements DisputeReader
{
    /** "Por vencer": el plazo cae dentro de estas horas. */
    private const DUE_SOON_HOURS = 72;

    public function __construct(private readonly ConnectionInterface $db) {}

    public function page(DisputeFilters $filters, PageRequest $page, DateTimeImmutable $now): Page
    {
        $base = $this->base();
        if ($filters->statuses !== []) {
            $base->whereIn('d.status', array_map(static fn (DisputeStatus $s): string => $s->value, $filters->statuses));
        }
        if ($filters->due === 'overdue') {
            $base->whereIn('d.status', self::active())->where('d.deadline_at', '<', Sql::dateTime($now));
        } elseif ($filters->due === 'soon') {
            $base->whereIn('d.status', self::active())
                ->where('d.deadline_at', '>=', Sql::dateTime($now))
                ->where('d.deadline_at', '<', Sql::dateTime(MexicoTime::addHours($now, self::DUE_SOON_HOURS)));
        }
        PanelSql::search($base, $page->q, ['b.folio', 'a.display_name', 'dn.full_name', 'd.provider_dispute_id', 'd.provider_payment_id']);

        $total = (clone $base)->count();
        $rows = $this->select($base)
            // En curso primero; dentro, el plazo más cercano primero.
            ->orderByRaw("CASE WHEN d.status IN ('open', 'submitted') THEN 0 ELSE 1 END")
            ->orderBy('d.deadline_at')
            ->orderBy('d.id')
            ->offset($page->offset())
            ->limit($page->perPage)
            ->get();

        $items = [];
        foreach ($rows as $row) {
            $items[] = self::toRow($row);
        }

        return new Page($items, $total, $page->page, $page->perPage);
    }

    public function summary(DateTimeImmutable $now): DisputeSummary
    {
        $active = $this->db->table('disputes')->whereIn('status', self::active());
        $nowSql = Sql::dateTime($now);

        return new DisputeSummary(
            active: (clone $active)->count(),
            overdue: (clone $active)->where('deadline_at', '<', $nowSql)->count(),
            dueSoon: (clone $active)->where('deadline_at', '>=', $nowSql)
                ->where('deadline_at', '<', Sql::dateTime(MexicoTime::addHours($now, self::DUE_SOON_HOURS)))->count(),
            activeAmount: Money::fromCents((int) (clone $active)->sum('amount_cents')),
        );
    }

    public function find(string $id): ?DisputeRow
    {
        $row = $this->select($this->base()->where('d.id', $id))->first();

        return $row === null ? null : self::toRow($row);
    }

    public function evidence(string $id): ?DisputeEvidence
    {
        $dispute = $this->find($id);
        if ($dispute === null) {
            return null;
        }
        if ($dispute->bookingId === null) {
            return new DisputeEvidence($dispute, null, []);
        }

        return new DisputeEvidence($dispute, $this->facts($dispute->bookingId), $this->events($dispute->bookingId, (string) $dispute->folio));
    }

    private function base(): Builder
    {
        return $this->db->table('disputes as d')
            ->leftJoin('bookings as b', 'b.id', '=', 'd.booking_id')
            ->leftJoin('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->leftJoin('users as dn', 'dn.id', '=', 'b.diner_id')
            ->leftJoin('users as rb', 'rb.id', '=', 'd.resolved_by');
    }

    private function select(Builder $query): Builder
    {
        return $query
            ->select([
                'd.id', 'd.booking_id', 'd.provider', 'd.provider_dispute_id', 'd.provider_payment_id', 'd.status', 'd.provider_status',
                'd.amount_cents', 'd.reason', 'd.opened_at', 'd.deadline_at', 'd.submitted_at', 'd.resolved_at', 'd.resolution',
                'b.folio', 'a.id as ally_id', 'a.display_name as ally_name', 'dn.full_name as diner_name', 'rb.full_name as resolver_name',
            ])
            ->selectRaw('EXISTS(SELECT 1 FROM payout_bookings pb WHERE pb.booking_id = d.booking_id) as ally_paid');
    }

    /** @return list<string> */
    private static function active(): array
    {
        return array_map(static fn (DisputeStatus $s): string => $s->value, DisputeStatus::active());
    }

    private static function toRow(object $row): DisputeRow
    {
        return new DisputeRow(
            id: (string) $row->id,
            bookingId: PanelSql::stringOrNull($row->booking_id),
            folio: PanelSql::stringOrNull($row->folio),
            allyId: PanelSql::stringOrNull($row->ally_id),
            allyName: PanelSql::stringOrNull($row->ally_name),
            dinerName: PanelSql::stringOrNull($row->diner_name),
            provider: (string) $row->provider,
            providerDisputeId: (string) $row->provider_dispute_id,
            providerPaymentId: PanelSql::stringOrNull($row->provider_payment_id),
            status: DisputeStatus::from((string) $row->status),
            providerStatus: PanelSql::stringOrNull($row->provider_status),
            amount: Money::fromCents((int) $row->amount_cents),
            reason: PanelSql::stringOrNull($row->reason),
            openedAt: Sql::requireDate($row->opened_at),
            deadlineAt: Sql::requireDate($row->deadline_at),
            submittedAt: Sql::toDate($row->submitted_at),
            resolvedAt: Sql::toDate($row->resolved_at),
            resolution: PanelSql::stringOrNull($row->resolution),
            resolvedByName: PanelSql::stringOrNull($row->resolver_name),
            allyPaid: (bool) $row->ally_paid,
        );
    }

    private function facts(string $bookingId): ?DisputeBookingFacts
    {
        // `b.*` para leer las columnas opcionales del check-in y de alergias sin fallar si aún no existen.
        $row = $this->db->table('bookings as b')
            ->join('users as dn', 'dn.id', '=', 'b.diner_id')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('packages as p', 'p.id', '=', 'b.package_id')
            ->join('zones as z', 'z.id', '=', 'b.zone_id')
            ->select(['b.*', 'dn.full_name as diner_name', 'dn.email as diner_email', 'dn.phone as diner_phone',
                'a.display_name as ally_name', 'a.type as ally_type', 'p.name_es as package_es', 'p.name_en as package_en',
                'z.name as zone_name'])
            ->where('b.id', $bookingId)
            ->first();
        if ($row === null) {
            return null;
        }
        $optional = static fn (string $column): mixed => property_exists($row, $column) ? $row->{$column} : null;

        return new DisputeBookingFacts(
            folio: (string) $row->folio,
            status: (string) $row->status,
            requestedAt: Sql::requireDate($row->created_at),
            termsVersion: (string) $row->terms_version,
            termsAcceptedAt: Sql::requireDate($row->terms_accepted_at),
            acceptedAt: Sql::toDate($row->accepted_at),
            paidAt: Sql::toDate($row->paid_at),
            startsAt: Sql::requireDate($row->starts_at),
            endsAt: Sql::requireDate($row->ends_at),
            completedAt: Sql::toDate($row->completed_at),
            address: (string) $row->address,
            zoneName: (string) $row->zone_name,
            guests: (int) $row->guests,
            packageName: new LocalizedText((string) $row->package_es, (string) $row->package_en),
            total: Money::fromCents((int) $row->total_cents),
            dinerName: (string) $row->diner_name,
            dinerEmail: (string) $row->diner_email,
            dinerPhone: (string) $row->diner_phone,
            allyName: (string) $row->ally_name,
            allyType: (string) $row->ally_type,
            onTheWayAt: self::date($optional('on_the_way_at')),
            startedAt: self::date($optional('started_at')),
            finishedAt: self::date($optional('finished_at')),
            allergens: self::text($optional('allergens')),
            allergySeverity: self::text($optional('allergy_severity')),
            allergiesConfirmedAt: self::date($optional('allergies_confirmed_at')),
        );
    }

    /** @return list<EvidenceEvent> */
    private function events(string $bookingId, string $folio): array
    {
        $events = [];
        foreach ($this->db->table('payments')->where('booking_id', $bookingId)->orderBy('created_at')->get() as $payment) {
            $amount = Money::fromCents((int) $payment->amount_cents)->format();
            $events[] = new EvidenceEvent(
                at: Sql::toDate($payment->paid_at) ?? Sql::requireDate($payment->created_at),
                kind: 'payment',
                summary: "Pago {$payment->status} por {$amount} ({$payment->provider} {$payment->provider_payment_id})",
                detail: $payment->anomaly === null ? null : "Anomalía: {$payment->anomaly}",
            );
        }
        if ($folio !== '') {
            foreach ($this->db->table('email_deliveries')
                ->select(['subject', 'to_address', 'sent_at', 'kind'])
                ->where('status', 'sent')
                ->where('subject', 'like', PanelSql::like($folio))
                ->orderBy('sent_at')
                ->get() as $email) {
                $events[] = new EvidenceEvent(
                    at: Sql::requireDate($email->sent_at),
                    kind: 'email',
                    summary: "Correo enviado: {$email->subject}",
                    detail: "Para {$email->to_address} ({$email->kind})",
                );
            }
        }
        foreach ($this->db->table('claims')->where('booking_id', $bookingId)->orderBy('created_at')->get() as $claim) {
            $events[] = new EvidenceEvent(Sql::requireDate($claim->created_at), 'claim', "Reclamación ({$claim->type}, {$claim->status})", (string) $claim->description);
        }
        foreach ($this->db->table('reviews')->where('booking_id', $bookingId)->get() as $review) {
            $events[] = new EvidenceEvent(Sql::requireDate($review->created_at), 'review', "Reseña del comensal: {$review->rating}/5", PanelSql::stringOrNull($review->comment));
        }
        foreach ($this->db->table('audit_log as l')
            ->leftJoin('users as u', 'u.id', '=', 'l.actor_id')
            ->select(['l.action', 'l.created_at', 'u.full_name'])
            ->where('l.entity', 'booking')
            ->whereIn('l.entity_id', [$folio, $bookingId])
            ->orderBy('l.created_at')
            ->orderBy('l.id')
            ->get() as $entry) {
            $events[] = new EvidenceEvent(
                at: Sql::requireDate($entry->created_at),
                kind: 'audit',
                summary: "Bitácora: {$entry->action}",
                detail: $entry->full_name === null ? 'Sistema' : (string) $entry->full_name,
            );
        }

        usort($events, static fn (EvidenceEvent $a, EvidenceEvent $b): int => $a->at <=> $b->at);

        return $events;
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? Sql::toDate($value) : null;
    }

    /** Texto o lista JSON (`["mariscos","nuez"]`) como texto legible; vacío = null. */
    private static function text(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $list = is_string($value) && str_starts_with(ltrim($value), '[') ? Sql::stringList($value) : null;
        $text = $list !== null ? implode(', ', $list) : (string) (is_scalar($value) ? $value : json_encode($value));

        return trim($text) === '' ? null : $text;
    }
}
