<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Reembolso pendiente de ejecutar. */
final readonly class RefundView
{
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $folio,
        public string $dinerName,
        public Money $amount,
        public Money $allyCharge,
        public string $reason,
        public DateTimeImmutable $createdAt,
    ) {}
}
