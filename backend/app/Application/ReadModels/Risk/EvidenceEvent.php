<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use DateTimeImmutable;

/** Un renglón fechado del paquete de evidencia (pago, correo enviado, reclamación, reseña o acción de la bitácora). */
final readonly class EvidenceEvent
{
    public function __construct(
        public DateTimeImmutable $at,
        /** `payment`, `email`, `claim`, `review` o `audit`. */
        public string $kind,
        public string $summary,
        public ?string $detail = null,
    ) {}
}
