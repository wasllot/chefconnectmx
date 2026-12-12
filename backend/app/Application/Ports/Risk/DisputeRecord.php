<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use App\Domain\Risk\DisputeStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Contracargo registrado. `bookingId` null = no se pudo asociar a un pago conocido (anomalía registrada). */
final readonly class DisputeRecord
{
    public function __construct(
        public string $id,
        public ?string $bookingId,
        public ?string $paymentId,
        public string $provider,
        public string $providerDisputeId,
        public DisputeStatus $status,
        public Money $amount,
        public DateTimeImmutable $openedAt,
        public DateTimeImmutable $deadlineAt,
    ) {}
}
