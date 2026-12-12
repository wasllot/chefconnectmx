<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use DateTimeImmutable;

/** Un correo de la bandeja de salida (sin el cuerpo). */
final readonly class EmailDeliveryRow
{
    public function __construct(
        public int $id,
        /** Aviso que lo originó (`booking.paymentConfirmed`, `account.claimOpened`…). */
        public string $kind,
        public string $to,
        public string $subject,
        public EmailDeliveryStatus $status,
        public int $attempts,
        public ?string $lastError,
        public ?DateTimeImmutable $nextAttemptAt,
        public ?DateTimeImmutable $sentAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
