<?php

declare(strict_types=1);

namespace App\Infrastructure\Payments;

use App\Application\Errors\PaymentGatewayError;
use App\Application\Ports\Clock;
use App\Application\Ports\IncomingWebhook;
use App\Application\Ports\Risk\ChargebackGateway;
use App\Domain\Risk\ChargebackSnapshot;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/**
 * Contracargos de la pasarela simulada (SOLO desarrollo y pruebas). `POST /dev/checkout/{folio}/chargeback` registra uno sobre el
 * pago aprobado de la reserva y entrega la notificación firmada al mismo `ProcessChargebackWebhook` que usa Mercado Pago real.
 * Se guardan en `simulated_chargebacks` (cada petición de PHP es un proceso nuevo).
 */
final class SimulatedChargebackGateway implements ChargebackGateway
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly SimulatedWebhookVerifier $verifier,
    ) {}

    /**
     * Contracargo simulado sobre el pago aprobado de la reserva con ese folio (por su total si no se indica monto). `null` si la
     * reserva no tiene un pago aprobado.
     */
    public function simulateForFolio(string $folio, ?int $amountCents = null, ?string $reason = null): ?string
    {
        $payment = $this->db->table('payments as p')
            ->join('bookings as b', 'b.id', '=', 'p.booking_id')
            ->select(['p.provider_payment_id', 'p.amount_cents'])
            ->where('b.folio', $folio)
            ->where('p.status', 'approved')
            ->orderBy('p.created_at')
            ->first();

        return $payment === null
            ? null
            : $this->simulateChargeback((string) $payment->provider_payment_id, $amountCents ?? (int) $payment->amount_cents, $reason);
    }

    /** Registra un contracargo simulado sobre un pago y devuelve su id (`SIM-CB-<pago>-<n>`). */
    public function simulateChargeback(string $providerPaymentId, int $amountCents, ?string $reason = null): string
    {
        $sequence = $this->db->table('simulated_chargebacks')->where('provider_payment_id', $providerPaymentId)->count() + 1;
        $id = "SIM-CB-{$providerPaymentId}-{$sequence}";
        $this->db->table('simulated_chargebacks')->insert([
            'provider_chargeback_id' => $id,
            'provider_payment_id' => $providerPaymentId,
            'amount_cents' => Money::fromCents($amountCents)->cents,
            'reason' => $reason,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);

        return $id;
    }

    /** La notificación de contracargo que mandaría la pasarela, ya firmada (solo `SimulatedWebhookVerifier` la acepta). */
    public function signedWebhookFor(string $providerChargebackId): IncomingWebhook
    {
        return new IncomingWebhook(
            headers: [SimulatedWebhookVerifier::SIGNATURE_HEADER => $this->verifier->sign($providerChargebackId)],
            query: ['data.id' => $providerChargebackId, 'type' => 'topic_chargebacks_wh'],
            body: ['type' => 'topic_chargebacks_wh', 'action' => 'created', 'data' => ['id' => $providerChargebackId]],
        );
    }

    public function getChargeback(string $providerChargebackId): ChargebackSnapshot
    {
        $row = $this->db->table('simulated_chargebacks')->where('provider_chargeback_id', $providerChargebackId)->first();
        if ($row === null) {
            throw new PaymentGatewayError("Contracargo simulado desconocido: {$providerChargebackId}");
        }

        // La pasarela del pago disputado (los pagos simulados se guardan como `simulated`).
        $provider = $this->db->table('payments')->where('provider_payment_id', $row->provider_payment_id)->value('provider');

        return new ChargebackSnapshot(
            provider: is_string($provider) ? $provider : SimulatedPaymentGateway::PROVIDER,
            providerChargebackId: (string) $row->provider_chargeback_id,
            providerPaymentIds: [(string) $row->provider_payment_id],
            amount: Money::fromCents((int) $row->amount_cents),
            currency: 'MXN',
            providerStatus: 'pending',
            reason: $row->reason === null ? null : (string) $row->reason,
            documentationDeadline: null,
            createdAt: Sql::requireDate($row->created_at),
            raw: ['simulated' => true],
        );
    }
}
