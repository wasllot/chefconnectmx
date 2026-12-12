<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Risk;

use App\Application\Ports\Risk\PayoutRiskRepository;
use App\Application\ReadModels\Risk\BlocklistEntryView;
use App\Application\ReadModels\Risk\PayoutRiskCandidate;
use App\Application\ReadModels\Risk\PayoutRiskReader;
use App\Domain\Risk\ClabeChangePolicy;
use App\Infrastructure\Persistence\Support\SensitiveDataCipher;
use App\Infrastructure\Persistence\Support\Sql;
use App\Infrastructure\Risk\ClabeFingerprint;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Lectura del antifraude de la CLABE (M-06). Para saber qué aliados tienen su CLABE vigente en la lista de bloqueo hay que
 * descifrarlas (solo se guarda la huella de la lista); con pocos cientos de aliados es barato y solo ocurre si la lista no está vacía.
 */
final class MySqlPayoutRiskReader implements PayoutRiskReader
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly PayoutRiskRepository $risk,
        private readonly SensitiveDataCipher $cipher,
        private readonly ClabeFingerprint $fingerprint,
    ) {}

    public function candidates(DateTimeImmutable $windowStart): array
    {
        $allyIds = array_fill_keys(
            $this->db->table('payout_holds')->whereNull('released_at')->distinct()->pluck('ally_id')->map(static fn (mixed $id): string => (string) $id)->all(),
            true,
        );
        foreach ($this->blocklistedAllyIds() as $allyId) {
            $allyIds[$allyId] = true;
        }
        if ($allyIds === []) {
            return [];
        }

        $names = $this->db->table('ally_profiles')->whereIn('id', array_keys($allyIds))->orderBy('display_name')->pluck('display_name', 'id')->all();
        $candidates = [];
        foreach ($names as $allyId => $name) {
            $candidates[] = $this->candidate((string) $allyId, (string) $name, $windowStart);
        }

        return $candidates;
    }

    public function forAlly(string $allyId, DateTimeImmutable $windowStart): ?PayoutRiskCandidate
    {
        $name = $this->db->table('ally_profiles')->where('id', $allyId)->value('display_name');

        return $name === null ? null : $this->candidate($allyId, (string) $name, $windowStart);
    }

    public function allyIdOfUser(string $userId): ?string
    {
        $id = $this->db->table('ally_profiles')->where('user_id', $userId)->value('id');

        return $id === null ? null : (string) $id;
    }

    public function blocklist(): array
    {
        $entries = [];
        foreach ($this->db->table('clabe_blocklist as l')
            ->leftJoin('users as u', 'u.id', '=', 'l.created_by')
            ->select(['l.id', 'l.bank_code', 'l.last4', 'l.reason', 'l.created_at', 'u.full_name'])
            ->orderBy('l.created_at', 'desc')
            ->orderBy('l.id', 'desc')
            ->get() as $row) {
            $entries[] = new BlocklistEntryView(
                id: (string) $row->id,
                bankCode: (string) $row->bank_code,
                last4: (string) $row->last4,
                reason: (string) $row->reason,
                createdAt: Sql::requireDate($row->created_at),
                createdByName: $row->full_name === null ? null : (string) $row->full_name,
            );
        }

        return $entries;
    }

    private function candidate(string $allyId, string $name, DateTimeImmutable $windowStart): PayoutRiskCandidate
    {
        $clabe = $this->risk->currentClabe($allyId);
        $lastChange = $this->db->table('clabe_changes')->where('ally_id', $allyId)->where('is_change', true)->max('created_at');

        return new PayoutRiskCandidate(
            allyId: $allyId,
            allyName: $name,
            clabeLast4: $clabe === null ? null : ClabeChangePolicy::last4($clabe),
            blocklisted: $clabe !== null && $this->risk->isBlocklisted($clabe),
            holds: $this->risk->unreleasedHolds($allyId),
            changesInWindow: $this->risk->countChangesSince($allyId, $windowStart),
            lastChangeAt: Sql::toDate($lastChange),
        );
    }

    /** @return list<string> */
    private function blocklistedAllyIds(): array
    {
        $blocked = array_fill_keys($this->db->table('clabe_blocklist')->pluck('fingerprint')->map(static fn (mixed $f): string => (string) $f)->all(), true);
        if ($blocked === []) {
            return [];
        }
        $allyIds = [];
        foreach ($this->db->table('ally_private_details')->whereNotNull('clabe')->select(['ally_id', 'clabe'])->get() as $row) {
            $clabe = $this->cipher->decrypt($row->clabe, 'clabe', ['allyId' => (string) $row->ally_id]);
            if ($clabe !== null && isset($blocked[$this->fingerprint->of($clabe)])) {
                $allyIds[] = (string) $row->ally_id;
            }
        }

        return $allyIds;
    }
}
