<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Application\Ports\ClaimStatus;

/** Lectura de reclamaciones completas (M-03). La autorización la decide el caso de uso con el alcance que pasa. */
interface ClaimReader
{
    /**
     * Reclamaciones del alcance, las más recientes primero (máx. `$limit`).
     *
     * @param  ?string  $dinerId  Solo las que abrió ese comensal.
     * @param  ?string  $allyUserId  Solo las de reservas del aliado de esa cuenta.
     * @return list<ClaimDetail>
     */
    public function list(?string $dinerId, ?string $allyUserId, ?ClaimStatus $status, ?string $bookingId, int $limit): array;

    public function find(string $claimId): ?ClaimDetail;

    public function findEvidence(string $evidenceId): ?ClaimEvidenceFile;
}
