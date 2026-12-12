<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Risk\ActiveHold;
use DateTimeImmutable;

/**
 * Antifraude de la CLABE (M-06). Participa en la transacción de `UnitOfWork` (`Repositories::$payoutRisk`). Las CLABE se reciben
 * en claro y el adaptador solo guarda su huella (HMAC) y sus 4 últimos dígitos.
 */
interface PayoutRiskRepository
{
    /** CLABE vigente del aliado, en claro (descifrada), o `null` si no tiene. */
    public function currentClabe(string $allyId): ?string;

    /** ¿Esta CLABE está en la lista de bloqueo? */
    public function isBlocklisted(string $clabe): bool;

    /** ¿La CLABE vigente del aliado está en la lista de bloqueo? */
    public function isCurrentClabeBlocklisted(string $allyId): bool;

    public function recordClabeChange(NewClabeChange $change): void;

    /** Cambios de CLABE (no primeras capturas) del aliado desde `$since`. */
    public function countChangesSince(string $allyId, DateTimeImmutable $since): int;

    public function createHold(NewPayoutHold $hold): void;

    /**
     * Retenciones del aliado no liberadas por el administrador (vigentes o con fecha ya cumplida).
     *
     * @return list<ActiveHold>
     */
    public function unreleasedHolds(string $allyId): array;

    /** Con candado de fila. */
    public function lockHold(string $holdId): ?PayoutHoldRecord;

    public function releaseHold(string $holdId, string $releasedBy, string $note, DateTimeImmutable $at): void;

    /** `false` si la CLABE ya estaba en la lista. */
    public function addToBlocklist(NewBlocklistEntry $entry): bool;

    /** `false` si no existía. */
    public function removeFromBlocklist(string $id): bool;
}
