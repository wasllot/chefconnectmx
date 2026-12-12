<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentWebhookVerifier;

/** Verificador simulado: la "firma" es válida si el encabezado coincide con `VALID_SIGNATURE`. */
final class FakeWebhookVerifier implements PaymentWebhookVerifier
{
    public const VALID_SIGNATURE = 'valid-signature';

    public function isAuthentic(IncomingWebhook $webhook): bool
    {
        return ($webhook->headers['x-signature'] ?? null) === self::VALID_SIGNATURE;
    }

    public function paymentIdOf(IncomingWebhook $webhook): ?string
    {
        return $webhook->query['data.id'] ?? null;
    }

    /** Webhook de pago como lo mandaría la pasarela (firma válida por omisión). */
    public static function webhookFor(string $paymentId, string $signature = self::VALID_SIGNATURE): IncomingWebhook
    {
        return new IncomingWebhook(
            headers: ['x-signature' => $signature],
            query: ['data.id' => $paymentId],
            body: ['type' => 'payment', 'data' => ['id' => $paymentId]],
        );
    }
}
