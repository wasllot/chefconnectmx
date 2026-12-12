<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Money;
use DateTimeImmutable;

/** Datos para crear el enlace de pago en la pasarela. */
final readonly class CheckoutRequest
{
    /**
     * @param  string  $folio  Folio de la reserva: viaja como referencia externa para reconciliar el pago.
     * @param  DateTimeImmutable  $expiresAt  El enlace de pago deja de ser válido en esta fecha (RF-10).
     * @param  array{success: string, failure: string, pending: string}  $backUrls  A dónde regresa la pasarela al comensal (`CheckoutLinks::returnUrls`).
     */
    public function __construct(
        public string $folio,
        public string $title,
        public Money $total,
        public string $payerEmail,
        public DateTimeImmutable $expiresAt,
        public string $notificationUrl,
        public array $backUrls,
    ) {}
}
