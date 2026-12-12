<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;

/** Pago registrado en nuestra base (lo que reportó la pasarela, ya persistido). */
final readonly class StoredPayment
{
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $providerPaymentId,
        public PaymentStatus $status,
        public Money $amount,
        public Money $gatewayFee,
        public ?PaymentAnomaly $anomaly,
    ) {}
}
