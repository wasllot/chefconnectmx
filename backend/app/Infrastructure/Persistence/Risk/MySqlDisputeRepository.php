<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Risk;

use App\Application\Ports\Clock;
use App\Application\Ports\Risk\DisputeRecord;
use App\Application\Ports\Risk\DisputeRepository;
use App\Application\Ports\Risk\NewDispute;
use App\Application\Ports\Risk\PaymentRef;
use App\Domain\Risk\DisputeStatus;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/** Contracargos (M-04). Comparte la conexión de `UnitOfWork`, así que participa en su transacción. */
final class MySqlDisputeRepository implements DisputeRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function findPayment(string $provider, string $providerPaymentId): ?PaymentRef
    {
        $row = $this->db->table('payments')
            ->select(['id', 'booking_id'])
            ->where('provider', $provider)
            ->where('provider_payment_id', $providerPaymentId)
            ->first();

        return $row === null ? null : new PaymentRef((string) $row->id, (string) $row->booking_id);
    }

    public function findByProviderId(string $provider, string $providerDisputeId): ?DisputeRecord
    {
        $row = $this->db->table('disputes')->where('provider', $provider)->where('provider_dispute_id', $providerDisputeId)->first();

        return $row === null ? null : self::toRecord($row);
    }

    public function lockById(string $id): ?DisputeRecord
    {
        $row = $this->db->table('disputes')->where('id', $id)->lockForUpdate()->first();

        return $row === null ? null : self::toRecord($row);
    }

    public function create(NewDispute $dispute): void
    {
        $now = Sql::dateTime($this->clock->now());
        $this->db->table('disputes')->insert([
            'id' => $dispute->id,
            'booking_id' => $dispute->bookingId,
            'payment_id' => $dispute->paymentId,
            'provider' => $dispute->provider,
            'provider_dispute_id' => $dispute->providerDisputeId,
            'provider_payment_id' => $dispute->providerPaymentId,
            'status' => DisputeStatus::Open->value,
            'provider_status' => $dispute->providerStatus === null ? null : mb_substr($dispute->providerStatus, 0, 60),
            'amount_cents' => $dispute->amount->cents,
            'currency' => mb_substr($dispute->currency, 0, 3),
            'reason' => $dispute->reason === null ? null : mb_substr($dispute->reason, 0, 120),
            'opened_at' => Sql::dateTime($dispute->openedAt),
            'deadline_at' => Sql::dateTime($dispute->deadlineAt),
            'raw' => Sql::json((object) $dispute->raw),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function updateFromProvider(string $id, ?string $providerStatus, array $raw, DateTimeImmutable $now): void
    {
        $this->db->table('disputes')->where('id', $id)->update([
            'provider_status' => $providerStatus === null ? null : mb_substr($providerStatus, 0, 60),
            'raw' => Sql::json((object) $raw),
            'updated_at' => Sql::dateTime($now),
        ]);
    }

    public function changeStatus(string $id, DisputeStatus $status, ?string $note, string $by, DateTimeImmutable $at): void
    {
        $changes = ['status' => $status->value, 'updated_at' => Sql::dateTime($at)];
        if ($status === DisputeStatus::Submitted) {
            $changes['submitted_at'] = Sql::dateTime($at);
        }
        if (! $status->isActive()) {
            $changes['resolved_at'] = Sql::dateTime($at);
            $changes['resolved_by'] = $by;
            $changes['resolution'] = $note;
        }
        $this->db->table('disputes')->where('id', $id)->update($changes);
    }

    public function activeBookingIds(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }
        $active = [];
        foreach ($this->db->table('disputes')
            ->whereIn('status', array_map(static fn (DisputeStatus $s): string => $s->value, DisputeStatus::active()))
            ->whereIn('booking_id', array_values(array_unique($bookingIds)))
            ->pluck('booking_id') as $bookingId) {
            $active[(string) $bookingId] = true;
        }

        return $active;
    }

    private static function toRecord(stdClass $row): DisputeRecord
    {
        return new DisputeRecord(
            id: (string) $row->id,
            bookingId: $row->booking_id === null ? null : (string) $row->booking_id,
            paymentId: $row->payment_id === null ? null : (string) $row->payment_id,
            provider: (string) $row->provider,
            providerDisputeId: (string) $row->provider_dispute_id,
            status: DisputeStatus::from((string) $row->status),
            amount: Money::fromCents((int) $row->amount_cents),
            openedAt: Sql::requireDate($row->opened_at),
            deadlineAt: Sql::requireDate($row->deadline_at),
        );
    }
}
