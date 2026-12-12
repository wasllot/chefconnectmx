<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

use App\Application\Actor;
use App\Domain\Risk\DisputeStatus;

/** El administrador registra el avance de un contracargo: evidencia enviada, ganado o perdido. */
final readonly class ChangeDisputeStatusInput
{
    public function __construct(
        public string $disputeId,
        public Actor $actor,
        public DisputeStatus $status,
        public string $note = '',
    ) {}
}
