<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Autentica las notificaciones de la pasarela y extrae a qué pago se refieren. */
interface PaymentWebhookVerifier
{
    /** `true` solo si la firma es válida (regla de seguridad no negociable). */
    public function isAuthentic(IncomingWebhook $webhook): bool;

    /** Identificador del pago, o `null` si la notificación no es sobre un pago. */
    public function paymentIdOf(IncomingWebhook $webhook): ?string;
}
