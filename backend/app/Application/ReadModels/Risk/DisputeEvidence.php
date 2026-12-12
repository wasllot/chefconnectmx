<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

/** Todo lo que entra en el paquete de evidencia de un contracargo (M-04). */
final readonly class DisputeEvidence
{
    /**
     * @param  list<EvidenceEvent>  $events  En orden cronológico.
     */
    public function __construct(
        public DisputeRow $dispute,
        public ?DisputeBookingFacts $booking,
        public array $events,
    ) {}
}
