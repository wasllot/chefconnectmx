<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentWebhookVerifier;
use Illuminate\Container\Attributes\Config;
use RuntimeException;

/**
 * Verificador de los webhooks de la pasarela simulada (SOLO desarrollo y pruebas).
 *
 * En el TS la firma era la constante `simulated`; aquí es un HMAC-SHA256 del id del pago con una clave derivada de `APP_KEY`, de
 * modo que nadie puede falsificar un pago aprobado aunque las rutas de desarrollo quedaran expuestas por error. Solo
 * `SimulatedPaymentGateway::signedWebhookFor()` produce webhooks que este verificador acepta.
 */
final class SimulatedWebhookVerifier implements PaymentWebhookVerifier
{
    public const SIGNATURE_HEADER = 'x-simulated-signature';

    public function __construct(
        #[Config('app.key')]
        private readonly ?string $appKey,
    ) {}

    public function isAuthentic(IncomingWebhook $webhook): bool
    {
        $paymentId = $this->paymentIdOf($webhook);
        $signature = $webhook->headers[self::SIGNATURE_HEADER] ?? '';
        if ($paymentId === null || $signature === '' || $this->appKey === null || $this->appKey === '') {
            return false;
        }

        return hash_equals($this->sign($paymentId), $signature);
    }

    public function paymentIdOf(IncomingWebhook $webhook): ?string
    {
        // `data_id`: así llega `data.id` si el webhook pasó por `$request->query()` de PHP (ver MercadoPagoWebhookVerifier).
        $id = $webhook->query['data.id'] ?? $webhook->query['data_id'] ?? null;

        return $id === '' ? null : $id;
    }

    /**
     * Firma del webhook de un pago simulado.
     *
     * @throws RuntimeException si no hay `APP_KEY` (sin ella cualquiera podría firmar)
     */
    public function sign(string $providerPaymentId): string
    {
        if ($this->appKey === null || $this->appKey === '') {
            throw new RuntimeException('APP_KEY está vacía: genera una con `php artisan key:generate` para usar la pasarela simulada');
        }

        // Etiqueta de dominio: la misma APP_KEY cifra otros datos; esta firma no debe servir para nada más.
        return hash_hmac('sha256', 'chefconnect:simulated-payment-webhook:'.$providerPaymentId, $this->appKey);
    }
}
