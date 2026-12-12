<?php

declare(strict_types=1);

namespace Tests\Integration\Payments;

use App\Application\Ports\IncomingWebhook;
use App\Infrastructure\Payments\MercadoPagoWebhookVerifier;
use PHPUnit\Framework\TestCase;

/** Firma del webhook de Mercado Pago (porta `mercado-pago.test.ts`, mismos escenarios). */
final class MercadoPagoWebhookVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    private MercadoPagoWebhookVerifier $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifier = new MercadoPagoWebhookVerifier(self::SECRET);
    }

    /**
     * @param  array{dataId?: string, requestId?: string, ts?: string, secret?: string, signature?: string}  $overrides
     */
    private static function signedWebhook(array $overrides = []): IncomingWebhook
    {
        $dataId = $overrides['dataId'] ?? '123456789';
        $requestId = $overrides['requestId'] ?? 'req-abc-1';
        $ts = $overrides['ts'] ?? '1704908010';
        $v1 = $overrides['signature'] ?? MercadoPagoWebhookVerifier::sign($overrides['secret'] ?? self::SECRET, $dataId, $requestId, $ts);

        return new IncomingWebhook(
            headers: ['x-signature' => "ts={$ts},v1={$v1}", 'x-request-id' => $requestId],
            query: ['data.id' => $dataId, 'type' => 'payment'],
            body: ['action' => 'payment.updated', 'type' => 'payment', 'data' => ['id' => $dataId]],
        );
    }

    /**
     * @param  array<string, string>|null  $headers
     * @param  array<string, string>|null  $query
     */
    private static function with(IncomingWebhook $webhook, ?array $headers = null, ?array $query = null): IncomingWebhook
    {
        return new IncomingWebhook($headers ?? $webhook->headers, $query ?? $webhook->query, $webhook->body);
    }

    public function test_acepta_una_firma_valida(): void
    {
        $this->assertTrue($this->verifier->isAuthentic(self::signedWebhook()));
    }

    public function test_rechaza_una_firma_calculada_con_otro_secreto(): void
    {
        $this->assertFalse($this->verifier->isAuthentic(self::signedWebhook(['secret' => 'otro-secreto'])));
    }

    public function test_rechaza_si_cambia_el_id_del_pago_la_marca_de_tiempo_o_la_peticion(): void
    {
        $valid = self::signedWebhook();

        $this->assertFalse($this->verifier->isAuthentic(self::with($valid, query: [...$valid->query, 'data.id' => '999'])));
        $this->assertFalse($this->verifier->isAuthentic(self::with($valid, headers: [...$valid->headers, 'x-request-id' => 'otra'])));
        $this->assertFalse($this->verifier->isAuthentic(self::with($valid, headers: [
            ...$valid->headers,
            'x-signature' => str_replace('ts=1704908010', 'ts=1', $valid->headers['x-signature']),
        ])));
    }

    public function test_rechaza_si_falta_el_encabezado_o_esta_mal_formado(): void
    {
        $this->assertFalse($this->verifier->isAuthentic(new IncomingWebhook([], ['data.id' => '1'], [])));
        $this->assertFalse($this->verifier->isAuthentic(new IncomingWebhook(['x-signature' => 'basura'], [], [])));
        $this->assertFalse($this->verifier->isAuthentic(new IncomingWebhook(['x-signature' => 'ts=1'], [], [])));
        $this->assertFalse($this->verifier->isAuthentic(self::signedWebhook(['signature' => 'abc'])));
    }

    public function test_el_id_alfanumerico_se_firma_en_minusculas(): void
    {
        $this->assertTrue($this->verifier->isAuthentic(self::signedWebhook(['dataId' => 'ABC123'])));
    }

    public function test_identifica_el_pago_de_una_notificacion_de_tipo_payment(): void
    {
        $this->assertSame('555', $this->verifier->paymentIdOf(self::signedWebhook(['dataId' => '555'])));
    }

    public function test_toma_el_id_del_cuerpo_si_no_viene_en_la_url(): void
    {
        $webhook = new IncomingWebhook([], [], ['type' => 'payment', 'data' => ['id' => 777]]);

        $this->assertSame('777', $this->verifier->paymentIdOf($webhook));
    }

    public function test_ignora_notificaciones_que_no_son_de_pagos(): void
    {
        $this->assertNull($this->verifier->paymentIdOf(new IncomingWebhook([], ['type' => 'merchant_order', 'data.id' => '1'], [])));
        $this->assertNull($this->verifier->paymentIdOf(new IncomingWebhook([], [], 'no es json')));
        $this->assertNull($this->verifier->paymentIdOf(new IncomingWebhook([], [], null)));
    }

    public function test_sin_secreto_configurado_ninguna_notificacion_es_autentica(): void
    {
        $this->assertFalse((new MercadoPagoWebhookVerifier(null))->isAuthentic(self::signedWebhook(['secret' => ''])));
        $this->assertFalse((new MercadoPagoWebhookVerifier(''))->isAuthentic(self::signedWebhook(['secret' => ''])));
    }

    public function test_la_firma_cubre_el_id_del_cuerpo_cuando_no_viene_en_la_url(): void
    {
        $signature = MercadoPagoWebhookVerifier::sign(self::SECRET, '4242', 'req-9', '1704908010');
        $webhook = new IncomingWebhook(
            ['x-signature' => "ts=1704908010,v1={$signature}", 'x-request-id' => 'req-9'],
            ['topic' => 'payment'],
            ['data' => ['id' => 4242]],
        );

        $this->assertTrue($this->verifier->isAuthentic($webhook));
        $this->assertSame('4242', $this->verifier->paymentIdOf($webhook));
    }

    public function test_acepta_data_id_cuando_php_renombra_el_parametro_de_la_url(): void
    {
        $valid = self::signedWebhook(['dataId' => '31337']);
        $renamed = self::with($valid, query: ['data_id' => '31337', 'type' => 'payment']);

        $this->assertTrue($this->verifier->isAuthentic($renamed));
        $this->assertSame('31337', $this->verifier->paymentIdOf($renamed));
    }

    public function test_un_cuerpo_con_tipos_invalidos_se_ignora_completo(): void
    {
        // Como el esquema zod del TS: si `data.id` no es texto ni número, no se usa nada del cuerpo.
        $this->assertNull($this->verifier->paymentIdOf(new IncomingWebhook([], [], ['type' => 'payment', 'data' => ['id' => true]])));
        $this->assertNull($this->verifier->paymentIdOf(new IncomingWebhook([], [], ['type' => 7, 'data' => ['id' => '1']])));
    }
}
