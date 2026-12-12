<?php

declare(strict_types=1);

namespace App\Application\Ports;

use DateTimeImmutable;

/** Enlace de un solo uso por guardar. Solo se guarda el SHA-256 del código; el código en claro va únicamente en el correo. */
final readonly class NewEmailLink
{
    public function __construct(
        public string $id,
        public string $userId,
        public EmailLinkType $type,
        /** SHA-256 (hexadecimal, 64 caracteres) del código. */
        public string $tokenHash,
        public DateTimeImmutable $expiresAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
