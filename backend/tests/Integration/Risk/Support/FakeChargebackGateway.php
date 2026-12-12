<?php

declare(strict_types=1);

namespace Tests\Integration\Risk\Support;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\Risk\ChargebackGateway;
use App\Domain\Risk\ChargebackSnapshot;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use Tests\Support\Fakes\FakeWebhookVerifier;
use Tests\Support\FixedClock;

/** Pasarela de contracargos simulada: la prueba registra qué contracargos "existen" en la pasarela. */
final class FakeChargebackGateway implements ChargebackGateway
{
    /** @var array<string, ChargebackSnapshot> */
    private array $chargebacks = [];

    public bool $down = false;

    /** El reloj de la prueba: un contracargo nuevo se abre "ahora" si no se indica otra fecha. */
    public function __construct(private readonly FixedClock $clock) {}

    /** @param  list<string>  $paymentIds */
    public function givenChargeback(
        string $id,
        array $paymentIds,
        Money $amount,
        ?DateTimeImmutable $deadline = null,
        string $status = 'pending',
        string $provider = 'mercadopago',
        ?DateTimeImmutable $createdAt = null,
    ): void {
        $this->chargebacks[$id] = new ChargebackSnapshot(
            provider: $provider,
            providerChargebackId: $id,
            providerPaymentIds: $paymentIds,
            amount: $amount,
            currency: 'MXN',
            providerStatus: $status,
            reason: 'Cargo desconocido',
            documentationDeadline: $deadline,
            createdAt: $createdAt ?? $this->clock->now(),
            raw: ['id' => $id, 'documentation_status' => $status],
        );
    }

    public function getChargeback(string $providerChargebackId): ChargebackSnapshot
    {
        if ($this->down) {
            throw new PaymentGatewayError('pasarela caída');
        }

        return $this->chargebacks[$providerChargebackId] ?? throw new PaymentGatewayError("contracargo desconocido: {$providerChargebackId}");
    }

    /** Notificación de contracargo (formato Webhooks de Mercado Pago) con firma válida por omisión. */
    public static function webhookFor(string $chargebackId, string $signature = FakeWebhookVerifier::VALID_SIGNATURE): IncomingWebhook
    {
        return new IncomingWebhook(
            headers: ['x-signature' => $signature],
            query: ['data.id' => $chargebackId, 'type' => 'topic_chargebacks_wh'],
            body: ['type' => 'topic_chargebacks_wh', 'action' => 'created', 'data' => ['id' => $chargebackId]],
        );
    }
}
