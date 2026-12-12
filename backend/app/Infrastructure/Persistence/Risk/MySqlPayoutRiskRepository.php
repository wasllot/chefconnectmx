<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Risk;

use App\Application\Ports\Clock;
use App\Application\Ports\Risk\NewBlocklistEntry;
use App\Application\Ports\Risk\NewClabeChange;
use App\Application\Ports\Risk\NewPayoutHold;
use App\Application\Ports\Risk\PayoutHoldRecord;
use App\Application\Ports\Risk\PayoutRiskRepository;
use App\Domain\Risk\ActiveHold;
use App\Domain\Risk\ClabeChangePolicy;
use App\Domain\Risk\PayoutHoldKind;
use App\Infrastructure\Persistence\Support\SensitiveDataCipher;
use App\Infrastructure\Persistence\Support\Sql;
use App\Infrastructure\Risk\ClabeFingerprint;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Antifraude de la CLABE (M-06). La CLABE vigente se lee descifrada de `ally_private_details` (la escribe el estudio del aliado);
 * aquí solo se guardan huellas y los 4 últimos dígitos.
 */
final class MySqlPayoutRiskRepository implements PayoutRiskRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly SensitiveDataCipher $cipher,
        private readonly ClabeFingerprint $fingerprint,
    ) {}

    public function currentClabe(string $allyId): ?string
    {
        $stored = $this->db->table('ally_private_details')->where('ally_id', $allyId)->value('clabe');

        return $this->cipher->decrypt($stored, 'clabe', ['allyId' => $allyId]);
    }

    public function isBlocklisted(string $clabe): bool
    {
        return $this->db->table('clabe_blocklist')->where('fingerprint', $this->fingerprint->of($clabe))->exists();
    }

    public function isCurrentClabeBlocklisted(string $allyId): bool
    {
        $clabe = $this->currentClabe($allyId);

        return $clabe !== null && $this->isBlocklisted($clabe);
    }

    public function recordClabeChange(NewClabeChange $change): void
    {
        $this->db->table('clabe_changes')->insert([
            'id' => $change->id,
            'ally_id' => $change->allyId,
            'fingerprint' => $this->fingerprint->of($change->clabe),
            'last4' => ClabeChangePolicy::last4($change->clabe),
            'bank_code' => ClabeChangePolicy::bankCode($change->clabe),
            'previous_last4' => $change->previousLast4,
            'is_change' => $change->isChange,
            'changed_by' => $change->changedBy,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    public function countChangesSince(string $allyId, DateTimeImmutable $since): int
    {
        return $this->db->table('clabe_changes')
            ->where('ally_id', $allyId)
            ->where('is_change', true)
            ->where('created_at', '>=', Sql::dateTime($since))
            ->count();
    }

    public function createHold(NewPayoutHold $hold): void
    {
        $this->db->table('payout_holds')->insert([
            'id' => $hold->id,
            'ally_id' => $hold->allyId,
            'kind' => $hold->kind->value,
            'held_until' => Sql::dateTimeOrNull($hold->heldUntil),
            'detail' => Sql::json((object) $hold->detail),
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    public function unreleasedHolds(string $allyId): array
    {
        $holds = [];
        foreach ($this->db->table('payout_holds')
            ->where('ally_id', $allyId)
            ->whereNull('released_at')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get() as $row) {
            $holds[] = new ActiveHold(
                id: (string) $row->id,
                kind: PayoutHoldKind::from((string) $row->kind),
                heldUntil: Sql::toDate($row->held_until),
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $holds;
    }

    public function lockHold(string $holdId): ?PayoutHoldRecord
    {
        $row = $this->db->table('payout_holds')->where('id', $holdId)->lockForUpdate()->first();

        return $row === null ? null : new PayoutHoldRecord(
            id: (string) $row->id,
            allyId: (string) $row->ally_id,
            kind: PayoutHoldKind::from((string) $row->kind),
            heldUntil: Sql::toDate($row->held_until),
            releasedAt: Sql::toDate($row->released_at),
        );
    }

    public function releaseHold(string $holdId, string $releasedBy, string $note, DateTimeImmutable $at): void
    {
        $this->db->table('payout_holds')->where('id', $holdId)->update([
            'released_at' => Sql::dateTime($at),
            'released_by' => $releasedBy,
            'release_note' => $note,
        ]);
    }

    public function addToBlocklist(NewBlocklistEntry $entry): bool
    {
        return $this->db->table('clabe_blocklist')->insertOrIgnore([
            'id' => $entry->id,
            'fingerprint' => $this->fingerprint->of($entry->clabe),
            'last4' => ClabeChangePolicy::last4($entry->clabe),
            'bank_code' => ClabeChangePolicy::bankCode($entry->clabe),
            'reason' => $entry->reason,
            'created_by' => $entry->createdBy,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]) === 1;
    }

    public function removeFromBlocklist(string $id): bool
    {
        return $this->db->table('clabe_blocklist')->where('id', $id)->delete() > 0;
    }
}
