<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

/** Ubicación de un archivo de evidencia y quiénes pueden abrirlo (el comensal de la reclamación y el aliado de la reserva). */
final readonly class ClaimEvidenceFile
{
    public function __construct(
        public string $id,
        public string $claimId,
        public string $path,
        public string $fileName,
        public string $contentType,
        public string $dinerId,
        public string $allyUserId,
    ) {}
}
