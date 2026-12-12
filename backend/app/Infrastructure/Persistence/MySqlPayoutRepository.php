<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\NewPayout;
use App\Application\Ports\PayoutRepository;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/** Liquidaciones (pagos por transferencia a los aliados) y las reservas que cubre cada una. */
final class MySqlPayoutRepository implements PayoutRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    /**
     * Todo o nada: si una de las reservas ya estaba liquidada, la llave única `payout_bookings.booking_id` rechaza la
     * inserción, se deshace también el pago (punto de guardado si ya hay una transacción abierta) y la excepción sube.
     */
    public function create(NewPayout $payout): void
    {
        $this->db->transaction(function () use ($payout): void {
            $this->db->table('payouts')->insert([
                'id' => $payout->id,
                'ally_id' => $payout->allyId,
                'amount_cents' => $payout->amount->cents,
                'paid_at' => Sql::dateTime($payout->paidAt),
                'transfer_reference' => $payout->transferReference,
                'registered_by' => $payout->registeredBy,
                'created_at' => Sql::dateTime($this->clock->now()),
            ]);
            if ($payout->bookingIds !== []) {
                $this->db->table('payout_bookings')->insert(array_map(
                    static fn (string $bookingId): array => ['payout_id' => $payout->id, 'booking_id' => $bookingId],
                    array_values($payout->bookingIds),
                ));
            }
        });
    }
}
