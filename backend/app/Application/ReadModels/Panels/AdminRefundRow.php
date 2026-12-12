<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Application\Ports\RefundStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Fila de la tabla de reembolsos (todos los estados). */
final readonly class AdminRefundRow
{
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $folio,
        public string $dinerName,
        public string $allyName,
        public ?string $paymentId,
        public Money $amount,
        public Money $allyCharge,
        public string $reason,
        public RefundStatus $status,
        public ?string $cancelledBy,
        public ?string $gatewayFeeBorneBy,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $executedAt,
        public ?string $executedByName,
    ) {}
}
