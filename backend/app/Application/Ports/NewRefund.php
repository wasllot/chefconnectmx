<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Booking\CancelledBy;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\Money;

/** Datos para registrar un reembolso pendiente (nace en estado `pending`). */
final readonly class NewRefund
{
    public function __construct(
        public string $id,
        public string $bookingId,
        public ?string $paymentId,
        public Money $amount,
        public string $reason,
        public ?CancelledBy $cancelledBy,
        public ?GatewayFeeBearer $gatewayFeeBorneBy,
        public Money $allyCharge,
    ) {}
}
