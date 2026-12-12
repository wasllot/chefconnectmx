<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\Checkout;
use App\Application\Ports\CheckoutRequest;
use App\Application\Ports\Clock;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\PaymentGateway;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\ConnectionInterface;

/**
 * Pasarela simulada SOLO para desarrollo local y pruebas (sin credenciales de Mercado Pago). En producción
 * `chefconnect:check` exige Mercado Pago real.
 *
 * El "checkout" es la página del front `/dev/checkout/<folio>`, desde la que se simula el pago con la ruta de la API
 * `POST /api/v1/dev/checkout/{folio}/pay`, que hace:
 *
 *     $paymentId = $gateway->simulatePayment($folio, $view->booking->props->total->cents, PaymentStatus::Approved);
 *     $processPaymentWebhook->execute($gateway->signedWebhookFor($paymentId));
 *
 * A diferencia del TS (que lo guardaba en memoria), los pagos simulados se guardan en la tabla `simulated_payments`: con PHP cada
 * petición es un proceso nuevo y el webhook se procesa en otra petición distinta de la que creó el pago.
 */
final class SimulatedPaymentGateway implements PaymentGateway
{
    public const PROVIDER = 'simulated';

    /** Comisión de demostración (≈ 3.5 % + IVA), igual que el TS. */
    private const DEMO_FEE_BASIS_POINTS = 406;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly SimulatedWebhookVerifier $verifier,
        #[Config('chefconnect.frontend_url')]
        private readonly string $frontendUrl,
    ) {}

    public function createCheckout(CheckoutRequest $request): Checkout
    {
        return new Checkout(
            url: rtrim($this->frontendUrl, '/').'/dev/checkout/'.rawurlencode($request->folio),
            providerReference: 'sim-'.$request->folio,
        );
    }

    /**
     * Simula que el comensal pagó (o que el pago falló) en la pasarela. Devuelve el id del pago a notificar con
     * `signedWebhookFor()`. El monto lo decide quien llama (normalmente el total de la reserva; otro monto sirve para probar
     * la anomalía `amount_mismatch`).
     */
    public function simulatePayment(string $folio, int $amountCents, PaymentStatus $status): string
    {
        $amount = Money::fromCents($amountCents);
        $now = $this->clock->now();
        $sequence = $this->db->table('simulated_payments')->where('folio', $folio)->count() + 1;
        $id = "SIM-{$folio}-{$sequence}";

        $this->db->table('simulated_payments')->insert([
            'provider_payment_id' => $id,
            'folio' => $folio,
            'amount_cents' => $amount->cents,
            'gateway_fee_cents' => $amount->percentage(self::DEMO_FEE_BASIS_POINTS)->cents,
            'status' => $status->value,
            'paid_at' => $status === PaymentStatus::Approved ? Sql::dateTime($now) : null,
            'created_at' => Sql::dateTime($now),
        ]);

        return $id;
    }

    /**
     * La notificación que mandaría la pasarela por ese pago, ya firmada (solo `SimulatedWebhookVerifier` la acepta). Tiene la
     * misma forma que la de Mercado Pago, así que pasa por el mismo `ProcessPaymentWebhook`.
     */
    public function signedWebhookFor(string $providerPaymentId): IncomingWebhook
    {
        return new IncomingWebhook(
            headers: [SimulatedWebhookVerifier::SIGNATURE_HEADER => $this->verifier->sign($providerPaymentId)],
            query: ['data.id' => $providerPaymentId, 'type' => 'payment'],
            body: ['type' => 'payment', 'data' => ['id' => $providerPaymentId]],
        );
    }

    public function getPayment(string $providerPaymentId): PaymentSnapshot
    {
        $row = $this->db->table('simulated_payments')->where('provider_payment_id', $providerPaymentId)->first();
        if ($row === null) {
            throw new PaymentGatewayError("Pago simulado desconocido: {$providerPaymentId}");
        }

        return new PaymentSnapshot(
            provider: self::PROVIDER,
            providerPaymentId: (string) $row->provider_payment_id,
            status: PaymentStatus::from((string) $row->status),
            amount: Money::fromCents((int) $row->amount_cents),
            currency: 'MXN',
            gatewayFee: Money::fromCents((int) $row->gateway_fee_cents),
            externalReference: (string) $row->folio,
            paidAt: Sql::toDate($row->paid_at),
            raw: ['simulated' => true],
        );
    }

    /**
     * Registra el reembolso simulado. Como en Mercado Pago, la misma llave de idempotencia devuelve el mismo reembolso (no se
     * registra dos veces). No exige que el pago exista (como el TS): los pagos de los datos de demostración no pasaron por aquí.
     */
    public function refund(string $providerPaymentId, Money $amount, string $idempotencyKey): string
    {
        $refundId = 'sim-refund-'.$idempotencyKey;

        $this->db->table('simulated_refunds')->insertOrIgnore([
            'idempotency_key' => $idempotencyKey,
            'provider_refund_id' => $refundId,
            'provider_payment_id' => $providerPaymentId,
            'amount_cents' => $amount->cents,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);

        return $refundId;
    }
}
