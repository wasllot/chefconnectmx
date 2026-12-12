<?php

declare(strict_types=1);

namespace Tests\Feature\Bookings;

use App\Application\Ports\PaymentWebhookVerifier;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Payments\MercadoPagoWebhookVerifier;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Tests\Support\Fakes\FakeWebhookVerifier;

/** `POST /api/v1/webhooks/mercadopago`: sin sesión, sin límite de uso, firma obligatoria. */
final class PaymentWebhookEndpointTest extends BookingApiTestCase
{
    private const URL = '/api/v1/webhooks/mercadopago';

    public function test_con_firma_valida_confirma_el_pago_y_responde_200_con_el_resultado(): void
    {
        $created = $this->submitAndAccept();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, providerPaymentId: 'MP-1', amount: Money::pesos(7800));

        // `data.id` en la URL conserva su nombre (PHP lo convertiría en `data_id`) y los encabezados llegan en minúsculas.
        $response = $this->postJson(self::URL.'?data.id=MP-1&type=payment', ['type' => 'payment', 'data' => ['id' => 'MP-1']], [
            'X-Signature' => FakeWebhookVerifier::VALID_SIGNATURE,
        ]);

        $response->assertOk()->assertExactJson(['data' => ['outcome' => 'confirmed']]);
        $this->assertSame(BookingStatus::Confirmed, $this->booking($created->bookingId)->status());

        $this->postJson(self::URL.'?data.id=MP-1&type=payment', [], ['X-Signature' => FakeWebhookVerifier::VALID_SIGNATURE])
            ->assertOk()
            ->assertExactJson(['data' => ['outcome' => 'duplicate']]);
    }

    public function test_con_firma_invalida_responde_401_y_no_cambia_nada(): void
    {
        $created = $this->submitAndAccept();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, providerPaymentId: 'MP-1', amount: Money::pesos(7800));

        $this->postJson(self::URL.'?data.id=MP-1&type=payment', [], ['X-Signature' => 'firma-falsa'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_webhook_signature');
        $this->postJson(self::URL.'?data.id=MP-1&type=payment')->assertUnauthorized();

        $this->assertSame(BookingStatus::Accepted, $this->booking($created->bookingId)->status());
    }

    public function test_los_casos_que_no_requieren_reintento_responden_200(): void
    {
        $headers = ['X-Signature' => FakeWebhookVerifier::VALID_SIGNATURE];

        // Notificación que no es de un pago.
        $this->postJson(self::URL, ['type' => 'merchant_order'], $headers)->assertOk()->assertExactJson(['data' => ['outcome' => 'ignored']]);

        // Pago sin reserva.
        $this->fakes->gateway->givenPayment(externalReference: 'CCMX-NOEXISTE', providerPaymentId: 'MP-9');
        $this->postJson(self::URL.'?data.id=MP-9', [], $headers)->assertOk()->assertExactJson(['data' => ['outcome' => 'unknown_booking']]);

        // Monto distinto: queda como anomalía.
        $created = $this->submitAndAccept();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, providerPaymentId: 'MP-2', amount: Money::pesos(10));
        $this->postJson(self::URL.'?data.id=MP-2', [], $headers)->assertOk()->assertExactJson(['data' => ['outcome' => 'flagged']]);
    }

    public function test_si_la_pasarela_no_responde_contesta_502_para_que_reintente(): void
    {
        $this->postJson(self::URL.'?data.id=MP-DESCONOCIDO', [], ['X-Signature' => FakeWebhookVerifier::VALID_SIGNATURE])
            ->assertStatus(502)
            ->assertJsonPath('error.code', 'payment_gateway_failure');
        $this->assertTrue($this->logger->has('error', 'webhook de pago'));
    }

    public function test_el_cuerpo_puede_no_ser_json(): void
    {
        $response = $this->call('POST', self::URL.'?topic=merchant_order', [], [], [], [
            'HTTP_X_SIGNATURE' => FakeWebhookVerifier::VALID_SIGNATURE,
            'CONTENT_TYPE' => 'text/plain',
        ], 'esto no es json');

        $response->assertOk()->assertExactJson(['data' => ['outcome' => 'ignored']]);
    }

    public function test_funciona_con_la_firma_real_de_mercado_pago(): void
    {
        $this->app->instance(PaymentWebhookVerifier::class, new MercadoPagoWebhookVerifier('secreto-de-prueba'));
        $created = $this->submitAndAccept();
        $this->fakes->gateway->givenPayment(externalReference: $created->folio, providerPaymentId: '123456789', amount: Money::pesos(7800));
        $signature = MercadoPagoWebhookVerifier::sign('secreto-de-prueba', '123456789', 'req-1', '1700000000');

        $this->postJson(self::URL.'?data.id=123456789&type=payment', ['action' => 'payment.updated', 'type' => 'payment', 'data' => ['id' => '123456789']], [
            'x-signature' => "ts=1700000000,v1={$signature}",
            'X-Request-Id' => 'req-1',
        ])->assertOk()->assertExactJson(['data' => ['outcome' => 'confirmed']]);

        $this->postJson(self::URL.'?data.id=123456789&type=payment', [], [
            'x-signature' => 'ts=1700000000,v1='.str_repeat('0', 64),
            'X-Request-Id' => 'req-1',
        ])->assertUnauthorized();
    }

    public function test_no_exige_sesion_ni_aplica_el_limite_de_uso(): void
    {
        $router = $this->app->make(Router::class);
        $middlewareOf = function (string $method, string $uri) use ($router): array {
            $route = $router->getRoutes()->match(Request::create($uri, $method));

            return $router->gatherRouteMiddleware($route);
        };
        $isThrottle = static fn (mixed $m): bool => is_string($m) && str_starts_with($m, ThrottleRequests::class);
        $isAuth = static fn (mixed $m): bool => is_string($m) && str_contains($m, 'Authenticate');

        $webhook = $middlewareOf('POST', self::URL);
        $this->assertSame([], array_values(array_filter($webhook, $isThrottle)));
        $this->assertSame([], array_values(array_filter($webhook, $isAuth)));

        // Comprobación del método: el resto de la API sí lleva límite de uso.
        $this->assertNotSame([], array_values(array_filter($middlewareOf('POST', '/api/v1/bookings'), $isThrottle)));

        $this->getJson(self::URL)->assertOk()->assertExactJson(['data' => ['status' => 'ok']]);
    }
}
