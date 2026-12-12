<?php

declare(strict_types=1);

namespace Tests\Integration\Payments;

use App\Application\UseCases\Support\CheckoutLinks;
use App\Domain\Shared\Locale;
use App\Infrastructure\Payments\ConfiguredCheckoutLinks;
use Tests\TestCase;

/** Enlaces de la pasarela: el webhook va a la API (`APP_URL`) y el regreso del comensal al front (`FRONTEND_URL`). */
final class ConfiguredCheckoutLinksTest extends TestCase
{
    public function test_mercado_pago_notifica_directo_a_la_api(): void
    {
        $links = new ConfiguredCheckoutLinks('https://api.chefconnectmx.com/', 'https://app.chefconnectmx.com');

        $this->assertSame('https://api.chefconnectmx.com/api/v1/webhooks/mercadopago', $links->notificationUrl());
    }

    public function test_el_comensal_regresa_a_su_reserva_en_el_front_y_en_su_idioma(): void
    {
        $links = new ConfiguredCheckoutLinks('https://api.chefconnectmx.com', 'https://app.chefconnectmx.com/');

        $this->assertSame([
            'success' => 'https://app.chefconnectmx.com/en/bookings/CCMX-ABCD2345?payment=success',
            'failure' => 'https://app.chefconnectmx.com/en/bookings/CCMX-ABCD2345?payment=failure',
            'pending' => 'https://app.chefconnectmx.com/en/bookings/CCMX-ABCD2345?payment=pending',
        ], $links->returnUrls('CCMX-ABCD2345', Locale::En));
        $this->assertSame('https://app.chefconnectmx.com/es/bookings/CCMX-ABCD2345?payment=success', $links->returnUrls('CCMX-ABCD2345', Locale::Es)['success']);
    }

    public function test_el_contenedor_lo_arma_con_app_url_y_frontend_url(): void
    {
        config(['app.url' => 'https://api.test', 'chefconnect.frontend_url' => 'https://front.test']);

        $links = $this->app->make(CheckoutLinks::class);

        $this->assertInstanceOf(ConfiguredCheckoutLinks::class, $links);
        $this->assertSame('https://api.test/api/v1/webhooks/mercadopago', $links->notificationUrl());
        $this->assertSame('https://front.test/es/bookings/CCMX-1?payment=pending', $links->returnUrls('CCMX-1', Locale::Es)['pending']);
    }
}
