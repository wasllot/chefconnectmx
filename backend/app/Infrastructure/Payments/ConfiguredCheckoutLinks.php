<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\UseCases\Support\CheckoutLinks;
use App\Domain\Shared\Locale;
use Illuminate\Container\Attributes\Config;

/**
 * Enlaces de la pasarela a partir de la configuración: Mercado Pago notifica directo a la API (`APP_URL`) y devuelve al comensal
 * a su reserva en el front (`FRONTEND_URL`), en el idioma de la interfaz.
 */
final class ConfiguredCheckoutLinks implements CheckoutLinks
{
    public function __construct(
        #[Config('app.url')]
        private readonly string $apiUrl,
        #[Config('chefconnect.frontend_url')]
        private readonly string $frontendUrl,
    ) {}

    public function notificationUrl(): string
    {
        return rtrim($this->apiUrl, '/').'/api/v1/webhooks/mercadopago';
    }

    public function returnUrls(string $folio, Locale $locale): array
    {
        $booking = rtrim($this->frontendUrl, '/').'/'.$locale->value.'/bookings/'.rawurlencode($folio);

        return [
            'success' => $booking.'?payment=success',
            'failure' => $booking.'?payment=failure',
            'pending' => $booking.'?payment=pending',
        ];
    }
}
