<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Pago con una anomalía que requiere revisión manual (hay dinero que no cuadra). */
final readonly class PaymentAnomalyView
{
    public function __construct(
        public string $paymentId,
        public string $bookingId,
        public string $folio,
        public PaymentAnomaly $anomaly,
        public string $providerPaymentId,
        public Money $amount,
        public Money $bookingTotal,
        public string $dinerName,
        public DateTimeImmutable $createdAt,
    ) {}
}
