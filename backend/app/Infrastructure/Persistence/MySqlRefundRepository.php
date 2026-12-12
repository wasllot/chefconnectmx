<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\NewRefund;
use App\Application\Ports\RefundRecord;
use App\Application\Ports\RefundRepository;
use App\Application\Ports\RefundStatus;
use App\Application\Ports\UnsettledAllyCharge;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/**
 * Reembolsos y cargos a aliados (equivale a `PostgresRefundRepository`). `created_at`/`updated_at` los escribe el repositorio
 * con el reloj inyectado (en PostgreSQL los ponía un trigger).
 */
final class MySqlRefundRepository implements RefundRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function create(NewRefund $refund): RefundRecord
    {
        $now = Sql::dateTime($this->clock->now());
        $this->db->table('refunds')->insert([
            'id' => $refund->id,
            'booking_id' => $refund->bookingId,
            'payment_id' => $refund->paymentId,
            'amount_cents' => $refund->amount->cents,
            'reason' => $refund->reason,
            'cancelled_by' => $refund->cancelledBy?->value,
            'gateway_fee_borne_by' => $refund->gatewayFeeBorneBy?->value,
            'ally_charge_cents' => $refund->allyCharge->cents,
            'ally_charge_payout_id' => null,
            'status' => RefundStatus::Pending->value,
            'provider_refund_id' => null,
            'executed_by' => null,
            'executed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return new RefundRecord(
            id: $refund->id,
            bookingId: $refund->bookingId,
            paymentId: $refund->paymentId,
            amount: $refund->amount,
            allyCharge: $refund->allyCharge,
            status: RefundStatus::Pending,
            providerRefundId: null,
        );
    }

    public function findById(string $id): ?RefundRecord
    {
        $row = $this->db->table('refunds')->where('id', $id)->first();

        return $row === null ? null : self::toRecord($row);
    }

    public function findPending(): array
    {
        $rows = $this->db->table('refunds')
            ->where('status', RefundStatus::Pending->value)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $records = [];
        foreach ($rows as $row) {
            $records[] = self::toRecord($row);
        }

        return $records;
    }

    public function unsettledAllyCharges(string $allyId): array
    {
        $rows = $this->db->table('refunds as r')
            ->join('bookings as b', 'b.id', '=', 'r.booking_id')
            ->select(['r.id', 'r.ally_charge_cents'])
            ->where('b.ally_id', $allyId)
            ->where('r.ally_charge_cents', '>', 0)
            ->whereNull('r.ally_charge_payout_id')
            ->orderBy('r.created_at')
            ->orderBy('r.id')
            ->get();

        $charges = [];
        foreach ($rows as $row) {
            $charges[] = new UnsettledAllyCharge((string) $row->id, Money::fromCents((int) $row->ally_charge_cents));
        }

        return $charges;
    }

    public function markAllyChargesSettled(array $refundIds, string $payoutId): void
    {
        if ($refundIds === []) {
            return;
        }

        $this->db->table('refunds')
            ->whereIn('id', $refundIds)
            ->update(['ally_charge_payout_id' => $payoutId, 'updated_at' => Sql::dateTime($this->clock->now())]);
    }

    public function totalRequestedFor(string $paymentId): Money
    {
        $total = $this->db->table('refunds')
            ->where('payment_id', $paymentId)
            ->where('status', '<>', RefundStatus::Failed->value)
            ->sum('amount_cents');

        // SUM de enteros llega como DECIMAL (texto); son centavos enteros.
        return Money::fromCents((int) $total);
    }

    public function markExecuted(string $id, string $providerRefundId, string $executedBy, DateTimeImmutable $executedAt): void
    {
        $this->db->table('refunds')->where('id', $id)->update([
            'status' => RefundStatus::Executed->value,
            'provider_refund_id' => $providerRefundId,
            'executed_by' => $executedBy,
            'executed_at' => Sql::dateTime($executedAt),
            'updated_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    private static function toRecord(stdClass $row): RefundRecord
    {
        return new RefundRecord(
            id: (string) $row->id,
            bookingId: (string) $row->booking_id,
            paymentId: $row->payment_id === null ? null : (string) $row->payment_id,
            amount: Money::fromCents((int) $row->amount_cents),
            allyCharge: Money::fromCents((int) $row->ally_charge_cents),
            status: RefundStatus::from((string) $row->status),
            providerRefundId: $row->provider_refund_id === null ? null : (string) $row->provider_refund_id,
        );
    }
}
