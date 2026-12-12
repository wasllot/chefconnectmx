<?php

declare(strict_types=1);

namespace App\Application\UseCases\Money;

use App\Application\Actor;
use App\Domain\Shared\Money;

/** Reembolso manual decidido por el administrador (`CreateManualRefundInput` del TS). */
final readonly class CreateManualRefundInput
{
    public function __construct(
        public string $bookingId,
        public string $paymentId,
        public Money $amount,
        public string $reason,
        public Actor $actor,
    ) {}
}
