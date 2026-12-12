<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Booking\RejectionCode;
use App\Domain\Shared\LocalizedText;
use DateTimeImmutable;

/** Plantilla de mensaje guardada de un aliado (A-02). `purpose` por ahora siempre es `rejection`. */
final readonly class StoredMessageTemplate
{
    public function __construct(
        public string $id,
        public string $allyId,
        public string $purpose,
        public string $name,
        public ?RejectionCode $reasonCode,
        public LocalizedText $body,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
