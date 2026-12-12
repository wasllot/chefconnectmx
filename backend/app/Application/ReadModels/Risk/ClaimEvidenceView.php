<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Risk\ClaimParty;
use DateTimeImmutable;

/** Un archivo de evidencia de una reclamación (sin su contenido: se descarga aparte). */
final readonly class ClaimEvidenceView
{
    public function __construct(
        public string $id,
        public ClaimParty $party,
        public string $fileName,
        public string $contentType,
        public int $sizeBytes,
        public DateTimeImmutable $createdAt,
    ) {}
}
