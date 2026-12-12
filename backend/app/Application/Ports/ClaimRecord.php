<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Booking\ClaimOutcome;
use App\Domain\Booking\ClaimType;
use DateTimeImmutable;

/** Reclamación registrada. */
final readonly class ClaimRecord
{
    /**
     * @param  list<string>  $evidencePaths  Rutas de los archivos de evidencia del comensal.
     * @param  ?DateTimeImmutable  $allyResponseDeadline  Plazo del aliado para responder (`null` en reclamaciones anteriores a M-03).
     */
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $openedBy,
        public ClaimType $type,
        public string $description,
        public array $evidencePaths,
        public ClaimStatus $status,
        public ?string $resolution,
        public ?DateTimeImmutable $allyResponseDeadline = null,
        public ?DateTimeImmutable $allyRespondedAt = null,
        public ?ClaimOutcome $outcome = null,
    ) {}
}
