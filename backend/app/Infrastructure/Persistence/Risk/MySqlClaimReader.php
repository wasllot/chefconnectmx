<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Risk;

use App\Application\Ports\ClaimStatus;
use App\Application\ReadModels\Risk\ClaimDetail;
use App\Application\ReadModels\Risk\ClaimEvidenceFile;
use App\Application\ReadModels\Risk\ClaimEvidenceView;
use App\Application\ReadModels\Risk\ClaimReader;
use App\Domain\Booking\ClaimOutcome;
use App\Domain\Booking\ClaimType;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Risk\ClaimParty;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/** Reclamaciones completas (M-03): reclamación, reserva, personas, evidencia y lo que aún se puede reembolsar. */
final class MySqlClaimReader implements ClaimReader
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function list(?string $dinerId, ?string $allyUserId, ?ClaimStatus $status, ?string $bookingId, int $limit): array
    {
        $query = $this->base();
        if ($dinerId !== null) {
            $query->where('b.diner_id', $dinerId);
        }
        if ($allyUserId !== null) {
            $query->where('a.user_id', $allyUserId);
        }
        if ($status !== null) {
            $query->where('c.status', $status->value);
        }
        if ($bookingId !== null) {
            $query->where('c.booking_id', $bookingId);
        }

        return $this->hydrate($query->orderBy('c.created_at', 'desc')->orderBy('c.id', 'desc')->limit($limit)->get()->all());
    }

    public function find(string $claimId): ?ClaimDetail
    {
        $row = $this->base()->where('c.id', $claimId)->first();

        return $row === null ? null : $this->hydrate([$row])[0];
    }

    public function findEvidence(string $evidenceId): ?ClaimEvidenceFile
    {
        $row = $this->db->table('claim_evidence as e')
            ->join('claims as c', 'c.id', '=', 'e.claim_id')
            ->join('bookings as b', 'b.id', '=', 'c.booking_id')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->select(['e.id', 'e.claim_id', 'e.storage_path', 'e.file_name', 'e.content_type', 'b.diner_id', 'a.user_id as ally_user_id'])
            ->where('e.id', $evidenceId)
            ->first();

        return $row === null ? null : new ClaimEvidenceFile(
            id: (string) $row->id,
            claimId: (string) $row->claim_id,
            path: (string) $row->storage_path,
            fileName: (string) $row->file_name,
            contentType: (string) $row->content_type,
            dinerId: (string) $row->diner_id,
            allyUserId: (string) $row->ally_user_id,
        );
    }

    private function base(): Builder
    {
        return $this->db->table('claims as c')
            ->join('bookings as b', 'b.id', '=', 'c.booking_id')
            ->join('users as u', 'u.id', '=', 'c.opened_by')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->leftJoin('users as rb', 'rb.id', '=', 'c.resolved_by')
            ->select([
                'c.id', 'c.booking_id', 'c.type', 'c.status', 'c.description', 'c.created_at', 'c.ally_response_deadline',
                'c.ally_response', 'c.ally_responded_at', 'c.resolution', 'c.outcome', 'c.refund_cents', 'c.credit_cents',
                'c.ally_charge_cents', 'c.refund_id', 'c.resolved_at', 'b.folio', 'b.diner_id', 'b.ally_id', 'b.total_cents',
                'b.ally_payout_cents', 'u.full_name as opener_name', 'a.display_name as ally_name', 'a.user_id as ally_user_id',
                'rb.full_name as resolver_name',
            ]);
    }

    /**
     * @param  array<int, object>  $rows
     * @return list<ClaimDetail>
     */
    private function hydrate(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $claimIds = array_map(static fn (object $row): string => (string) $row->id, $rows);
        $bookingIds = array_values(array_unique(array_map(static fn (object $row): string => (string) $row->booking_id, $rows)));
        $evidence = $this->evidenceOf($claimIds);
        $refundable = $this->refundableOf($bookingIds);

        $details = [];
        foreach ($rows as $row) {
            $id = (string) $row->id;
            $details[] = new ClaimDetail(
                id: $id,
                bookingId: (string) $row->booking_id,
                folio: (string) $row->folio,
                type: ClaimType::from((string) $row->type),
                status: ClaimStatus::from((string) $row->status),
                description: (string) $row->description,
                dinerId: (string) $row->diner_id,
                openedByName: (string) $row->opener_name,
                allyId: (string) $row->ally_id,
                allyUserId: (string) $row->ally_user_id,
                allyName: (string) $row->ally_name,
                createdAt: Sql::requireDate($row->created_at),
                allyResponseDeadline: Sql::toDate($row->ally_response_deadline),
                allyResponse: $row->ally_response === null ? null : (string) $row->ally_response,
                allyRespondedAt: Sql::toDate($row->ally_responded_at),
                evidence: $evidence[$id] ?? [],
                resolution: $row->resolution === null ? null : (string) $row->resolution,
                outcome: $row->outcome === null ? null : ClaimOutcome::tryFrom((string) $row->outcome),
                refundAmount: $row->refund_cents === null ? null : Money::fromCents((int) $row->refund_cents),
                creditAmount: $row->credit_cents === null ? null : Money::fromCents((int) $row->credit_cents),
                allyCharge: Money::fromCents((int) $row->ally_charge_cents),
                refundId: $row->refund_id === null ? null : (string) $row->refund_id,
                resolvedAt: Sql::toDate($row->resolved_at),
                resolvedByName: $row->resolver_name === null ? null : (string) $row->resolver_name,
                paidTotal: Money::fromCents((int) $row->total_cents),
                allyPayout: Money::fromCents((int) $row->ally_payout_cents),
                refundable: $refundable[(string) $row->booking_id] ?? Money::zero(),
            );
        }

        return $details;
    }

    /**
     * @param  list<string>  $claimIds
     * @return array<string, list<ClaimEvidenceView>>
     */
    private function evidenceOf(array $claimIds): array
    {
        $byClaim = [];
        foreach ($this->db->table('claim_evidence')
            ->select(['id', 'claim_id', 'party', 'file_name', 'content_type', 'size_bytes', 'created_at'])
            ->whereIn('claim_id', $claimIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get() as $row) {
            $byClaim[(string) $row->claim_id][] = new ClaimEvidenceView(
                id: (string) $row->id,
                party: ClaimParty::from((string) $row->party),
                fileName: (string) $row->file_name,
                contentType: (string) $row->content_type,
                sizeBytes: (int) $row->size_bytes,
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $byClaim;
    }

    /**
     * Lo que se puede devolver del pago aprobado de cada reserva (el mismo pago que elige `PaymentRepository::findApprovedFor`):
     * su monto menos los reembolsos pedidos o ejecutados.
     *
     * @param  list<string>  $bookingIds
     * @return array<string, Money>
     */
    private function refundableOf(array $bookingIds): array
    {
        /** @var array<string, array{id: string, amount: int}> $payments */
        $payments = [];
        foreach ($this->db->table('payments')
            ->select(['id', 'booking_id', 'amount_cents'])
            ->whereIn('booking_id', $bookingIds)
            ->where('status', PaymentStatus::Approved->value)
            ->whereNull('anomaly')
            ->orderByRaw('paid_at is null')
            ->orderBy('paid_at')
            ->orderBy('created_at')
            ->get() as $row) {
            $payments[(string) $row->booking_id] ??= ['id' => (string) $row->id, 'amount' => (int) $row->amount_cents];
        }
        if ($payments === []) {
            return [];
        }

        $requested = $this->db->table('refunds')
            ->whereIn('payment_id', array_values(array_map(static fn (array $p): string => $p['id'], $payments)))
            ->where('status', '<>', 'failed')
            ->groupBy('payment_id')
            ->selectRaw('payment_id, COALESCE(SUM(amount_cents), 0) as total')
            ->pluck('total', 'payment_id')
            ->all();

        $refundable = [];
        foreach ($payments as $bookingId => $payment) {
            $left = $payment['amount'] - (int) ($requested[$payment['id']] ?? 0);
            $refundable[$bookingId] = Money::fromCents(max(0, $left));
        }

        return $refundable;
    }
}
