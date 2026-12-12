<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Money;

/** Reembolso registrado. */
final readonly class RefundRecord
{
    public function __construct(
        public string $id,
        public string $bookingId,
        public ?string $paymentId,
        public Money $amount,
        public Money $allyCharge,
        public RefundStatus $status,
        public ?string $providerRefundId,
    ) {}
}
