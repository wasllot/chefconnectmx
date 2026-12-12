<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Lo que reporta la pasarela sobre un pago (ya traducido a nuestro vocabulario). */
final readonly class PaymentSnapshot
{
    public function __construct(
        public string $provider,
        public string $providerPaymentId,
        public PaymentStatus $status,
        public Money $amount,
        public string $currency,
        /** Comisión que cobró la pasarela (0 si aún no se conoce). */
        public Money $gatewayFee,
        /** Folio de la reserva que enviamos como referencia externa al crear el cobro. */
        public string $externalReference,
        public ?DateTimeImmutable $paidAt,
        /** Respuesta cruda de la pasarela (para auditoría). */
        public mixed $raw,
    ) {}
}
