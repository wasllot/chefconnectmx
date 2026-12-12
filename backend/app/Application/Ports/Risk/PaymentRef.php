<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

/** Pago nuestro que corresponde a un id de la pasarela, y su reserva. */
final readonly class PaymentRef
{
    public function __construct(
        public string $paymentId,
        public string $bookingId,
    ) {}
}
