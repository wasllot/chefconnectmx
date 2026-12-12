<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use DateTimeImmutable;

/** Un correo guardado en la bandeja de desarrollo (`outbox_messages`). */
final readonly class OutboxMessage
{
    public function __construct(
        public int $id,
        public string $to,
        public string $subject,
        public string $text,
        public string $html,
        public DateTimeImmutable $createdAt,
    ) {}
}
