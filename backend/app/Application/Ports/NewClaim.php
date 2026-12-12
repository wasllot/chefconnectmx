<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Booking\ClaimType;
use DateTimeImmutable;

/** Datos de una reclamación nueva (nace en estado `open`). */
final readonly class NewClaim
{
    /**
     * @param  list<string>  $evidencePaths  Rutas de la evidencia del comensal (copia en `claims.evidence_paths`).
     * @param  ?DateTimeImmutable  $allyResponseDeadline  Plazo del aliado para responder.
     */
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $openedBy,
        public ClaimType $type,
        public string $description,
        public array $evidencePaths,
        public ?DateTimeImmutable $allyResponseDeadline = null,
    ) {}
}
