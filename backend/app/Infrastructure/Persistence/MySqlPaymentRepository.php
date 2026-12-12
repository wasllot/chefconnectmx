<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\PaymentRepository;
use App\Application\Ports\StoredPayment;
use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Expression;
use stdClass;
use UnexpectedValueException;

/**
 * Pagos tal como los reporta la pasarela (equivale a `PostgresPaymentRepository`). La llave natural es
 * `(provider, provider_payment_id)`: cada notificación del mismo pago actualiza la misma fila.
 */
final class MySqlPaymentRepository implements PaymentRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    public function upsert(string $bookingId, PaymentSnapshot $payment, ?PaymentAnomaly $anomaly): StoredPayment
    {
        $now = Sql::dateTime($this->clock->now());

        // INSERT … ON DUPLICATE KEY UPDATE sobre la llave única (provider, provider_payment_id): atómico, sin carreras.
        $this->db->table('payments')->upsert(
            [
                'id' => $this->ids->uuid(),
                'booking_id' => $bookingId,
                'provider' => $payment->provider,
                'provider_payment_id' => $payment->providerPaymentId,
                'status' => $payment->status->value,
                'amount_cents' => $payment->amount->cents,
                'currency' => $payment->currency,
                'gateway_fee_cents' => $payment->gatewayFee->cents,
                'anomaly' => $anomaly?->value,
                'raw' => Sql::json($payment->raw ?? new stdClass),
                'paid_at' => Sql::dateTimeOrNull($payment->paidAt),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['provider', 'provider_payment_id'],
            [
                'status',
                'amount_cents',
                'gateway_fee_cents',
                'raw',
                'paid_at',
                // Una anomalía ya registrada no se borra porque llegue otra notificación del mismo pago.
                'anomaly' => new Expression('coalesce(values(`anomaly`), `anomaly`)'),
                'updated_at',
            ],
        );

        $row = $this->db->table('payments')
            ->where('provider', $payment->provider)
            ->where('provider_payment_id', $payment->providerPaymentId)
            ->first();

        return $row === null
            ? throw new UnexpectedValueException("El pago {$payment->providerPaymentId} no quedó registrado")
            : self::toStoredPayment($row);
    }

    public function findApprovedFor(string $bookingId): ?StoredPayment
    {
        $row = $this->db->table('payments')
            ->where('booking_id', $bookingId)
            ->where('status', PaymentStatus::Approved->value)
            ->whereNull('anomaly')
            // El primero que se pagó (NULL al final, como el ORDER BY ascendente de PostgreSQL).
            ->orderByRaw('paid_at is null')
            ->orderBy('paid_at')
            ->orderBy('created_at')
            ->first();

        return $row === null ? null : self::toStoredPayment($row);
    }

    public function findById(string $id): ?StoredPayment
    {
        $row = $this->db->table('payments')->where('id', $id)->first();

        return $row === null ? null : self::toStoredPayment($row);
    }

    private static function toStoredPayment(stdClass $row): StoredPayment
    {
        return new StoredPayment(
            id: (string) $row->id,
            bookingId: (string) $row->booking_id,
            providerPaymentId: (string) $row->provider_payment_id,
            status: PaymentStatus::from((string) $row->status),
            amount: Money::fromCents((int) $row->amount_cents),
            gatewayFee: Money::fromCents((int) $row->gateway_fee_cents),
            anomaly: $row->anomaly === null ? null : PaymentAnomaly::from((string) $row->anomaly),
        );
    }
}
