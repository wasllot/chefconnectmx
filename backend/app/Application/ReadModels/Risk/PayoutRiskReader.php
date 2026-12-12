<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use DateTimeImmutable;

/** Lectura del antifraude de la CLABE (M-06). */
interface PayoutRiskReader
{
    /**
     * Aliados con alguna retención sin liberar o con su CLABE vigente en la lista de bloqueo, por nombre.
     *
     * @return list<PayoutRiskCandidate>
     */
    public function candidates(DateTimeImmutable $windowStart): array;

    /** Datos del aliado (aunque no tenga nada retenido); `null` si el aliado no existe. */
    public function forAlly(string $allyId, DateTimeImmutable $windowStart): ?PayoutRiskCandidate;

    /** Perfil de aliado de esa cuenta, o `null`. */
    public function allyIdOfUser(string $userId): ?string;

    /**
     * La lista de bloqueo, lo más reciente primero.
     *
     * @return list<BlocklistEntryView>
     */
    public function blocklist(): array;
}
