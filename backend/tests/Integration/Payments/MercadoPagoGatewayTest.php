<?php

declare(strict_types=1);

namespace Tests\Integration\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Payments\MercadoPagoGateway;
use App\Infrastructure\Payments\MercadoPagoWebhookVerifier;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FixedClock;
use Tests\Support\Time;
use Tests\TestCase;

/** Pasarela de Mercado Pago contra su API simulada con `Http::fake` (petición exacta, mapeo del pago, reembolso y errores). */
final class MercadoPagoGatewayTest extends TestCase
{
    private const TOKEN = 'TEST-1234567890-token';

    /** @var array<string, mixed> Respuesta real de la API de pagos (la misma del TS). */
    private const RAW_PAYMENT = [
        'id' => 98765,
        'status' => 'approved',
        'transaction_amount' => 7800.5,
        'currency_id' => 'MXN',
        'external_reference' => 'CCMX-ABCD2345',
        'date_approved' => '2027-01-10T12:00:00.000-06:00',
        'fee_details' => [
            ['amount' => 281.5, 'fee_payer' => 'collector'],
            ['amount' => 10, 'fee_payer' => 'payer'],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function gateway(?string $token = self::TOKEN): MercadoPagoGateway
    {
        return new MercadoPagoGateway($this->app->make(HttpFactory::class), new FixedClock, $token);
    }

    private static function checkoutRequest(): CheckoutRequest
    {
        return new CheckoutRequest(
            folio: 'CCMX-ABCD2345',
            title: 'Paquete VIP — Mariana Ortega',
            total: Money::fromCents(780_050),
            payerEmail: 'valeria.moreno@example.test',
            expiresAt: Time::hoursFromNow(24),
            notificationUrl: 'https://api.test/api/v1/webhooks/mercadopago',
            backUrls: [
                'success' => 'https://app.test/es/bookings/CCMX-ABCD2345?payment=success',
                'failure' => 'https://app.test/es/bookings/CCMX-ABCD2345?payment=failure',
                'pending' => 'https://app.test/es/bookings/CCMX-ABCD2345?payment=pending',
            ],
        );
    }

    public function test_crea_la_preferencia_de_checkout_pro_con_el_folio_como_referencia_externa(): void
    {
        Http::fake(['api.mercadopago.com/checkout/preferences' => Http::response([
            'id' => '123-pref-abc',
            'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=123-pref-abc',
        ], 201)]);

        $checkout = $this->gateway()->createCheckout(self::checkoutRequest());

        $this->assertSame('https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=123-pref-abc', $checkout->url);
        $this->assertSame('123-pref-abc', $checkout->providerReference);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $this->assertSame('POST', $request->method());
            $this->assertSame('https://api.mercadopago.com/checkout/preferences', $request->url());
            $this->assertSame('Bearer '.self::TOKEN, $request->header('Authorization')[0]);
            // Misma llave → mismo enlace: el folio y la expiración (ms) identifican la preferencia.
            $this->assertSame('preference-CCMX-ABCD2345-1799690400000', $request->header('X-Idempotency-Key')[0]);
            $this->assertSame([
                'items' => [[
                    'id' => 'CCMX-ABCD2345',
                    'title' => 'Paquete VIP — Mariana Ortega',
                    'quantity' => 1,
                    'unit_price' => 7800.5,
                    'currency_id' => 'MXN',
                ]],
                'external_reference' => 'CCMX-ABCD2345',
                'payer' => ['email' => 'valeria.moreno@example.test'],
                'notification_url' => 'https://api.test/api/v1/webhooks/mercadopago',
                'back_urls' => [
                    'success' => 'https://app.test/es/bookings/CCMX-ABCD2345?payment=success',
                    'failure' => 'https://app.test/es/bookings/CCMX-ABCD2345?payment=failure',
                    'pending' => 'https://app.test/es/bookings/CCMX-ABCD2345?payment=pending',
                ],
                'auto_return' => 'approved',
                'expires' => true,
                'expiration_date_from' => '2027-01-10T18:00:00.000Z',
                'expiration_date_to' => '2027-01-11T18:00:00.000Z',
            ], $request->data());

            return true;
        });
    }

    public function test_si_mercado_pago_no_devuelve_el_enlace_es_un_fallo_de_la_pasarela(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['id' => 'pref-sin-enlace'], 201)]);

        $this->expectException(PaymentGatewayError::class);
        $this->expectExceptionMessage('Mercado Pago no devolvió el enlace de pago');
        $this->gateway()->createCheckout(self::checkoutRequest());
    }

    public function test_consulta_el_pago_y_lo_convierte_a_nuestro_modelo(): void
    {
        Http::fake(['api.mercadopago.com/v1/payments/98765' => Http::response(self::RAW_PAYMENT)]);

        $payment = $this->gateway()->getPayment('98765');

        $this->assertSame('mercadopago', $payment->provider);
        $this->assertSame('98765', $payment->providerPaymentId);
        $this->assertSame(PaymentStatus::Approved, $payment->status);
        $this->assertSame(780_050, $payment->amount->cents);
        $this->assertSame(28_150, $payment->gatewayFee->cents);
        $this->assertSame('CCMX-ABCD2345', $payment->externalReference);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.mercadopago.com/v1/payments/98765'
            && $request->header('Authorization')[0] === 'Bearer '.self::TOKEN);
    }

    /**
     * @return list<array{?string, PaymentStatus}>
     */
    public static function statuses(): array
    {
        return [
            ['approved', PaymentStatus::Approved],
            ['rejected', PaymentStatus::Rejected],
            ['cancelled', PaymentStatus::Cancelled],
            ['refunded', PaymentStatus::Refunded],
            ['charged_back', PaymentStatus::ChargedBack],
            ['pending', PaymentStatus::Pending],
            ['in_process', PaymentStatus::Pending],
            ['authorized', PaymentStatus::Pending],
            ['in_mediation', PaymentStatus::Pending],
            [null, PaymentStatus::Pending],
        ];
    }

    #[DataProvider('statuses')]
    public function test_estados_de_pago_de_mercado_pago(?string $input, PaymentStatus $expected): void
    {
        $this->assertSame($expected, MercadoPagoGateway::mapStatus($input));
    }

    public function test_convierte_pesos_a_centavos_exactos_y_suma_solo_la_comision_que_paga_el_comercio(): void
    {
        $payment = MercadoPagoGateway::toSnapshot(self::RAW_PAYMENT);

        $this->assertSame('mercadopago', $payment->provider);
        $this->assertSame('98765', $payment->providerPaymentId);
        $this->assertSame(PaymentStatus::Approved, $payment->status);
        $this->assertSame('MXN', $payment->currency);
        $this->assertSame('CCMX-ABCD2345', $payment->externalReference);
        $this->assertSame(780_050, $payment->amount->cents);
        $this->assertSame(28_150, $payment->gatewayFee->cents);
        $this->assertEquals(new DateTimeImmutable('2027-01-10T18:00:00.000Z'), $payment->paidAt);
        $this->assertSame('2027-01-10T18:00:00.000Z', $payment->paidAt?->format('Y-m-d\TH:i:s.v\Z'));
        $this->assertSame(self::RAW_PAYMENT, $payment->raw);
    }

    public function test_sin_comisiones_reportadas_la_comision_es_cero(): void
    {
        $raw = self::RAW_PAYMENT;
        unset($raw['fee_details']);

        $this->assertTrue(MercadoPagoGateway::toSnapshot($raw)->gatewayFee->isZero());
    }

    public function test_un_pago_sin_aprobar_no_tiene_fecha_de_pago(): void
    {
        $raw = [...self::RAW_PAYMENT, 'status' => 'in_process'];
        unset($raw['date_approved']);

        $payment = MercadoPagoGateway::toSnapshot($raw);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->paidAt);
    }

    public function test_rechaza_respuestas_incompletas_en_vez_de_adivinar(): void
    {
        foreach (['external_reference', 'transaction_amount', 'id'] as $missing) {
            $raw = self::RAW_PAYMENT;
            unset($raw[$missing]);
            try {
                MercadoPagoGateway::toSnapshot($raw);
                $this->fail("Debió rechazar la respuesta sin {$missing}");
            } catch (PaymentGatewayError $error) {
                $this->assertStringContainsString('incompleta', $error->getMessage());
            }
        }
    }

    public function test_reembolsa_con_la_llave_de_idempotencia(): void
    {
        Http::fake(['api.mercadopago.com/v1/payments/98765/refunds' => Http::response(['id' => 1_234_567, 'status' => 'approved'], 201)]);

        $refundId = $this->gateway()->refund('98765', Money::fromCents(125_050), 'refund-00000000-0000-4000-9000-000000000077');

        $this->assertSame('1234567', $refundId);
        Http::assertSent(function (Request $request): bool {
            $this->assertSame('POST', $request->method());
            $this->assertSame('https://api.mercadopago.com/v1/payments/98765/refunds', $request->url());
            $this->assertSame('refund-00000000-0000-4000-9000-000000000077', $request->header('X-Idempotency-Key')[0]);
            $this->assertSame(['amount' => 1250.5], $request->data());

            return true;
        });
    }

    public function test_un_reembolso_sin_confirmacion_es_un_fallo_de_la_pasarela(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['status' => 'approved'], 201)]);

        $this->expectException(PaymentGatewayError::class);
        $this->expectExceptionMessage('Mercado Pago no confirmó el reembolso');
        $this->gateway()->refund('98765', Money::fromCents(100), 'refund-x');
    }

    public function test_un_error_http_se_lanza_como_payment_gateway_error_sin_exponer_el_token(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response(['message' => 'invalid access token'], 401)]);

        try {
            $this->gateway()->getPayment('98765');
            $this->fail('Debió lanzar PaymentGatewayError');
        } catch (PaymentGatewayError $error) {
            $this->assertStringContainsString('401', $error->getMessage());
            $this->assertStringNotContainsString(self::TOKEN, $error->getMessage());
        }
    }

    public function test_un_fallo_de_red_se_lanza_como_payment_gateway_error(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::failedConnection('cURL error 28: Operation timed out')]);

        try {
            $this->gateway()->refund('98765', Money::fromCents(100), 'refund-x');
            $this->fail('Debió lanzar PaymentGatewayError');
        } catch (PaymentGatewayError $error) {
            $this->assertStringContainsString('timed out', $error->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $error->getPrevious());
        }
    }

    public function test_una_respuesta_que_no_es_json_es_un_fallo_de_la_pasarela(): void
    {
        Http::fake(['api.mercadopago.com/*' => Http::response('<html>Bad gateway</html>', 200)]);

        $this->expectException(PaymentGatewayError::class);
        $this->gateway()->getPayment('98765');
    }

    public function test_sin_token_no_llama_a_la_api(): void
    {
        Http::fake();

        try {
            $this->gateway(null)->getPayment('98765');
            $this->fail('Debió lanzar PaymentGatewayError');
        } catch (PaymentGatewayError $error) {
            $this->assertStringContainsString('MERCADOPAGO_ACCESS_TOKEN', $error->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_con_payments_driver_mercadopago_el_contenedor_usa_la_pasarela_real_con_su_configuracion(): void
    {
        config([
            'chefconnect.payments.driver' => 'mercadopago',
            'chefconnect.payments.mercadopago.access_token' => self::TOKEN,
            'chefconnect.payments.mercadopago.webhook_secret' => 'whsec_test_secret',
        ]);
        Http::fake(['api.mercadopago.com/*' => Http::response(self::RAW_PAYMENT)]);

        $gateway = $this->app->make(PaymentGateway::class);
        $verifier = $this->app->make(PaymentWebhookVerifier::class);

        $this->assertInstanceOf(MercadoPagoGateway::class, $gateway);
        $this->assertInstanceOf(MercadoPagoWebhookVerifier::class, $verifier);
        $gateway->getPayment('98765');
        Http::assertSent(fn (Request $request): bool => $request->header('Authorization')[0] === 'Bearer '.self::TOKEN);
    }
}
