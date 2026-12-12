<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\ClaimRecord;
use App\Application\Ports\ClaimRepository;
use App\Application\Ports\ClaimStatus;
use App\Application\Ports\Clock;
use App\Application\Ports\NewClaim;
use App\Application\Ports\Risk\NewClaimEvidence;
use App\Domain\Booking\ClaimOutcome;
use App\Domain\Booking\ClaimSettlement;
use App\Domain\Booking\ClaimType;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/** Reclamaciones de los comensales; una abierta retiene el pago al aliado de esa reserva. Con su evidencia y resolución (M-03). */
final class MySqlClaimRepository implements ClaimRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function create(NewClaim $claim): ClaimRecord
    {
        $now = Sql::dateTime($this->clock->now());
        $this->db->table('claims')->insert([
            'id' => $claim->id,
            'booking_id' => $claim->bookingId,
            'opened_by' => $claim->openedBy,
            'type' => $claim->type->value,
            'description' => $claim->description,
            'evidence_paths' => Sql::json(array_values($claim->evidencePaths)),
            'ally_response_deadline' => Sql::dateTimeOrNull($claim->allyResponseDeadline),
            'status' => ClaimStatus::Open->value,
            'resolution' => null,
            'resolved_by' => null,
            'resolved_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return new ClaimRecord(
            id: $claim->id,
            bookingId: $claim->bookingId,
            openedBy: $claim->openedBy,
            type: $claim->type,
            description: $claim->description,
            evidencePaths: array_values($claim->evidencePaths),
            status: ClaimStatus::Open,
            resolution: null,
            allyResponseDeadline: $claim->allyResponseDeadline,
        );
    }

    public function findById(string $id): ?ClaimRecord
    {
        $row = $this->db->table('claims')->where('id', $id)->first();

        return $row === null ? null : self::toClaim($row);
    }

    public function lockById(string $id): ?ClaimRecord
    {
        $row = $this->db->table('claims')->where('id', $id)->lockForUpdate()->first();

        return $row === null ? null : self::toClaim($row);
    }

    public function resolve(
        string $id,
        string $resolution,
        string $resolvedBy,
        DateTimeImmutable $resolvedAt,
        ?ClaimSettlement $settlement = null,
        ?string $refundId = null,
    ): void {
        $refunded = $settlement !== null && $settlement->refund->isPositive();
        $credited = $settlement !== null && $settlement->credit->isPositive();
        $this->db->table('claims')->where('id', $id)->update([
            'status' => ClaimStatus::Resolved->value,
            'resolution' => $resolution,
            'resolved_by' => $resolvedBy,
            'resolved_at' => Sql::dateTime($resolvedAt),
            'outcome' => ($settlement->outcome ?? ClaimOutcome::NoChange)->value,
            'refund_cents' => $refunded ? $settlement->refund->cents : null,
            'credit_cents' => $credited ? $settlement->credit->cents : null,
            'ally_charge_cents' => $settlement === null ? 0 : $settlement->allyCharge->cents,
            'refund_id' => $refundId,
            'updated_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    public function recordAllyResponse(string $id, string $response, DateTimeImmutable $respondedAt): void
    {
        $this->db->table('claims')->where('id', $id)->update([
            'ally_response' => $response,
            'ally_responded_at' => Sql::dateTime($respondedAt),
            'updated_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    public function addEvidence(NewClaimEvidence $evidence): void
    {
        $this->db->table('claim_evidence')->insert([
            'id' => $evidence->id,
            'claim_id' => $evidence->claimId,
            'party' => $evidence->party->value,
            'uploaded_by' => $evidence->uploadedBy,
            'storage_path' => $evidence->storagePath,
            'file_name' => $evidence->fileName,
            'content_type' => $evidence->contentType,
            'size_bytes' => $evidence->sizeBytes,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    public function openBookingIds(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }
        $open = [];
        $rows = $this->db->table('claims')
            ->where('status', ClaimStatus::Open->value)
            ->whereIn('booking_id', array_values(array_unique($bookingIds)))
            ->pluck('booking_id');
        foreach ($rows as $bookingId) {
            $open[(string) $bookingId] = true;
        }

        return $open;
    }

    private static function toClaim(stdClass $row): ClaimRecord
    {
        return new ClaimRecord(
            id: (string) $row->id,
            bookingId: (string) $row->booking_id,
            openedBy: (string) $row->opened_by,
            type: ClaimType::from((string) $row->type),
            description: (string) $row->description,
            evidencePaths: Sql::stringList($row->evidence_paths),
            status: ClaimStatus::from((string) $row->status),
            resolution: $row->resolution === null ? null : (string) $row->resolution,
            allyResponseDeadline: Sql::toDate($row->ally_response_deadline ?? null),
            allyRespondedAt: Sql::toDate($row->ally_responded_at ?? null),
            outcome: isset($row->outcome) ? ClaimOutcome::tryFrom((string) $row->outcome) : null,
        );
    }
}
