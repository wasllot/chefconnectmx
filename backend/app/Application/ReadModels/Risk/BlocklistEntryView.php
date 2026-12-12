<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use DateTimeImmutable;

/** CLABE en la lista de bloqueo: solo banco y 4 últimos dígitos (la CLABE completa nunca se guarda en claro). */
final readonly class BlocklistEntryView
{
    public function __construct(
        public string $id,
        public string $bankCode,
        public string $last4,
        public string $reason,
        public DateTimeImmutable $createdAt,
        public ?string $createdByName,
    ) {}
}
