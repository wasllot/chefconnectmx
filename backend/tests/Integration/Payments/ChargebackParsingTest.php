<?php

declare(strict_types=1);

namespace Tests\Integration\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\IncomingWebhook;
use App\Infrastructure\Payments\ChargebackTopicReader;
use App\Infrastructure\Payments\MercadoPagoChargebackGateway;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Avisos y respuestas de contracargos de Mercado Pago (sin red). */
final class ChargebackParsingTest extends TestCase
{
    #[Test]
    public function reconoce_el_tema_de_contracargos_en_la_url_o_en_el_cuerpo(): void
    {
        $reader = new ChargebackTopicReader;

        $this->assertSame('CB-1', $reader->chargebackIdOf(new IncomingWebhook([], ['type' => 'topic_chargebacks_wh', 'data.id' => 'CB-1'], null)));
        $this->assertSame('CB-2', $reader->chargebackIdOf(new IncomingWebhook([], ['topic' => 'chargebacks', 'id' => 'CB-2'], null)));
        $this->assertSame('123', $reader->chargebackIdOf(new IncomingWebhook([], [], ['type' => 'topic_chargebacks_wh', 'data' => ['id' => 123]])));
        $this->assertNull($reader->chargebackIdOf(new IncomingWebhook([], ['type' => 'payment', 'data.id' => 'MP-1'], null)));
        $this->assertNull($reader->chargebackIdOf(new IncomingWebhook([], ['data.id' => 'MP-1'], ['type' => 'payment'])));
        $this->assertNull($reader->chargebackIdOf(new IncomingWebhook([], ['type' => 'chargebacks'], null)));
    }

    #[Test]
    public function convierte_la_respuesta_de_la_api_de_contracargos(): void
    {
        $received = new DateTimeImmutable('2027-01-10T18:00:00Z');
        $snapshot = MercadoPagoChargebackGateway::toSnapshot([
            'id' => 2087654321,
            'payments' => [1310000001, ['id' => '1310000002']],
            'amount' => 7800.5,
            'currency' => 'MXN',
            'documentation_status' => 'pending',
            'date_documentation_deadline' => '2027-01-18T23:59:59.000-04:00',
            'date_created' => '2027-01-09T10:00:00.000-04:00',
        ], $received);

        $this->assertSame('mercadopago', $snapshot->provider);
        $this->assertSame('2087654321', $snapshot->providerChargebackId);
        $this->assertSame(['1310000001', '1310000002'], $snapshot->providerPaymentIds);
        $this->assertSame(780_050, $snapshot->amount->cents);
        $this->assertSame('pending', $snapshot->providerStatus);
        $this->assertEquals(new DateTimeImmutable('2027-01-19T03:59:59Z'), $snapshot->documentationDeadline);
        $this->assertEquals(new DateTimeImmutable('2027-01-09T14:00:00Z'), $snapshot->createdAt);
        $this->assertEquals(new DateTimeZone('UTC'), $snapshot->createdAt->getTimezone());

        $noDate = MercadoPagoChargebackGateway::toSnapshot(['id' => '1', 'payments' => [], 'amount' => 10], $received);
        $this->assertEquals($received, $noDate->createdAt);
        $this->assertNull($noDate->documentationDeadline);
    }

    #[Test]
    public function una_respuesta_incompleta_se_rechaza(): void
    {
        $this->expectException(PaymentGatewayError::class);
        MercadoPagoChargebackGateway::toSnapshot(['id' => '1', 'amount' => 'mucho'], new DateTimeImmutable('2027-01-10T18:00:00Z'));
    }
}
