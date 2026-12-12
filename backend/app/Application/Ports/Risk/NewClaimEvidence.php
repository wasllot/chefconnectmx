<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Risk\ClaimParty;

/** Archivo de evidencia de una reclamación, ya guardado en el disco privado (`EvidenceStorage`). */
final readonly class NewClaimEvidence
{
    public function __construct(
        public string $id,
        public string $claimId,
        public ClaimParty $party,
        public string $uploadedBy,
        public string $storagePath,
        public string $fileName,
        /** Tipo real por la firma del archivo. */
        public string $contentType,
        public int $sizeBytes,
    ) {}
}
