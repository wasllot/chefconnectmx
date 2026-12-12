<?php

declare(strict_types=1);

namespace Tests\Integration\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Payments\SimulatedPaymentGateway;
use App\Infrastructure\Payments\SimulatedWebhookVerifier;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\IntegrationTestCase;
use Tests\Support\Time;

/**
 * Pasarela simulada de desarrollo: guarda los pagos en la base (cada petición de PHP es un proceso nuevo) y solo acepta los
 * webhooks que ella misma firmó con una clave derivada de APP_KEY.
 */
final class SimulatedPaymentGatewayTest extends IntegrationTestCase
{
    private const FOLIO = 'CCMX-ABCD2345';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'chefconnect.frontend_url' => 'https://app.test']);
    }

    private function gateway(): SimulatedPaymentGateway
    {
        return $this->app->make(SimulatedPaymentGateway::class);
    }

    private function verifier(): SimulatedWebhookVerifier
    {
        return $this->app->make(SimulatedWebhookVerifier::class);
    }

    public function test_con_payments_driver_simulated_el_contenedor_usa_la_pasarela_simulada(): void
    {
        $this->assertInstanceOf(SimulatedPaymentGateway::class, $this->app->make(PaymentGateway::class));
        $this->assertInstanceOf(SimulatedWebhookVerifier::class, $this->app->make(PaymentWebhookVerifier::class));
    }

    public function test_el_enlace_de_pago_lleva_a_la_pagina_de_pago_simulado_del_front(): void
    {
        $checkout = $this->gateway()->createCheckout(new CheckoutRequest(
            folio: self::FOLIO,
            title: 'Paquete VIP',
            total: Money::pesos(5000),
            payerEmail: 'valeria.moreno@example.test',
            expiresAt: Time::hoursFromNow(24),
            notificationUrl: 'http://localhost/api/v1/webhooks/mercadopago',
            backUrls: ['success' => 's', 'failure' => 'f', 'pending' => 'p'],
        ));

        $this->assertSame('https://app.test/dev/checkout/'.self::FOLIO, $checkout->url);
        $this->assertSame('sim-'.self::FOLIO, $checkout->providerReference);
    }

    public function test_un_pago_simulado_aprobado_se_consulta_como_lo_haria_la_pasarela(): void
    {
        $paymentId = $this->gateway()->simulatePayment(self::FOLIO, 500_000, PaymentStatus::Approved);

        $this->assertSame('SIM-'.self::FOLIO.'-1', $paymentId);
        // Otra instancia (otra petición) lo encuentra: vive en la base, no en memoria.
        $payment = $this->app->make(SimulatedPaymentGateway::class)->getPayment($paymentId);
        $this->assertSame('simulated', $payment->provider);
        $this->assertSame($paymentId, $payment->providerPaymentId);
        $this->assertSame(PaymentStatus::Approved, $payment->status);
        $this->assertSame(500_000, $payment->amount->cents);
        $this->assertSame('MXN', $payment->currency);
        $this->assertSame(Money::fromCents(500_000)->percentage(406)->cents, $payment->gatewayFee->cents); // ≈ 3.5 % + IVA
        $this->assertSame(20_300, $payment->gatewayFee->cents);
        $this->assertSame(self::FOLIO, $payment->externalReference);
        $this->assertEquals(Time::now(), $payment->paidAt);
        $this->assertSame(['simulated' => true], $payment->raw);
    }

    public function test_un_pago_rechazado_no_tiene_fecha_de_pago_y_cada_intento_tiene_su_propio_id(): void
    {
        $first = $this->gateway()->simulatePayment(self::FOLIO, 500_000, PaymentStatus::Rejected);
        $second = $this->gateway()->simulatePayment(self::FOLIO, 499_900, PaymentStatus::Approved);

        $this->assertSame('SIM-'.self::FOLIO.'-1', $first);
        $this->assertSame('SIM-'.self::FOLIO.'-2', $second);
        $rejected = $this->gateway()->getPayment($first);
        $this->assertSame(PaymentStatus::Rejected, $rejected->status);
        $this->assertNull($rejected->paidAt);
        // El monto es el que se pidió (sirve para probar la anomalía de monto distinto).
        $this->assertSame(499_900, $this->gateway()->getPayment($second)->amount->cents);
    }

    public function test_un_pago_desconocido_es_un_fallo_de_la_pasarela(): void
    {
        $this->expectException(PaymentGatewayError::class);
        $this->gateway()->getPayment('SIM-NO-EXISTE-1');
    }

    public function test_el_webhook_firmado_lo_acepta_el_verificador_y_apunta_al_pago(): void
    {
        $paymentId = $this->gateway()->simulatePayment(self::FOLIO, 500_000, PaymentStatus::Approved);

        $webhook = $this->gateway()->signedWebhookFor($paymentId);

        $verifier = $this->app->make(PaymentWebhookVerifier::class);
        $this->assertTrue($verifier->isAuthentic($webhook));
        $this->assertSame($paymentId, $verifier->paymentIdOf($webhook));
        $this->assertSame(['data.id' => $paymentId, 'type' => 'payment'], $webhook->query);
        $this->assertSame(['type' => 'payment', 'data' => ['id' => $paymentId]], $webhook->body);
    }

    public function test_una_firma_falsa_o_de_otro_pago_se_rechaza(): void
    {
        $paymentId = $this->gateway()->simulatePayment(self::FOLIO, 500_000, PaymentStatus::Approved);
        $valid = $this->gateway()->signedWebhookFor($paymentId);
        $verifier = $this->verifier();
        $header = SimulatedWebhookVerifier::SIGNATURE_HEADER;

        // La constante del TS ya no sirve.
        $this->assertFalse($verifier->isAuthentic(new IncomingWebhook([$header => 'simulated'], $valid->query, $valid->body)));
        // Sin firma.
        $this->assertFalse($verifier->isAuthentic(new IncomingWebhook([], $valid->query, $valid->body)));
        // La firma de un pago no sirve para otro (p. ej. aprobar uno que se registró rechazado).
        $other = $this->gateway()->simulatePayment(self::FOLIO, 500_000, PaymentStatus::Rejected);
        $this->assertFalse($verifier->isAuthentic(new IncomingWebhook($valid->headers, ['data.id' => $other, 'type' => 'payment'], $valid->body)));
        // Sin id del pago.
        $this->assertFalse($verifier->isAuthentic(new IncomingWebhook($valid->headers, [], $valid->body)));
        // Firmada con otra APP_KEY (otra instalación).
        $foreign = new SimulatedWebhookVerifier('base64:'.base64_encode(str_repeat('z', 32)));
        $this->assertFalse($foreign->isAuthentic($valid));
    }

    public function test_sin_app_key_no_se_puede_firmar_ni_verificar(): void
    {
        $verifier = new SimulatedWebhookVerifier('');
        $signed = $this->gateway()->signedWebhookFor('SIM-X-1');

        $this->assertFalse($verifier->isAuthentic($signed));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_KEY');
        $verifier->sign('SIM-X-1');
    }

    public function test_el_reembolso_simulado_es_idempotente(): void
    {
        $paymentId = $this->gateway()->simulatePayment(self::FOLIO, 500_000, PaymentStatus::Approved);

        $first = $this->gateway()->refund($paymentId, Money::fromCents(250_000), 'refund-00000000-0000-4000-9000-000000000001');
        $again = $this->gateway()->refund($paymentId, Money::fromCents(250_000), 'refund-00000000-0000-4000-9000-000000000001');
        $other = $this->gateway()->refund($paymentId, Money::fromCents(10_000), 'refund-00000000-0000-4000-9000-000000000002');

        $this->assertSame('sim-refund-refund-00000000-0000-4000-9000-000000000001', $first);
        $this->assertSame($first, $again);
        $this->assertNotSame($first, $other);
        $this->assertSame(2, DB::table('simulated_refunds')->count());
        $this->assertSame(260_000, (int) DB::table('simulated_refunds')->where('provider_payment_id', $paymentId)->sum('amount_cents'));
    }
}
