<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Errors\ConcurrencyError;
use App\Application\Errors\SlotTakenError;
use App\Application\Ports\BookingRepository;
use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\HeldEvent;
use App\Infrastructure\Persistence\Support\Sql;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Reservas en MySQL/MariaDB (equivale a `postgres-booking-repository.ts`).
 *
 * ## Garantía de no empalme
 *
 * PostgreSQL impedía dos eventos apartados empalmados de un mismo aliado con una restricción de exclusión
 * (`bookings_ally_no_overlap`). MySQL no la tiene, así que la garantiza este repositorio en `insert` y `update` siempre que el
 * estado resultante aparte la fecha (`BookingStatus::holdsSlot()`: `accepted`, `confirmed`, `completed`, `settled`):
 *
 * 1. Dentro de una transacción (si no hay una abierta, abre la suya: sin transacción el candado no protegería nada).
 * 2. Toma el candado de la fila del aliado: `SELECT id FROM ally_profiles WHERE id = ? FOR UPDATE`. Todas las escrituras que
 *    apartan fecha de ese aliado pasan por aquí, así que quedan en fila india hasta que la transacción que lo tiene termine.
 * 3. Busca otra reserva del aliado que aparte fecha con `starts_at < :fin AND ends_at > :inicio` (intervalo semiabierto `[)`,
 *    como el `tstzrange` de PostgreSQL: un evento que empieza justo cuando otro termina no se empalma), excluyendo la propia.
 *    Esa consulta es una **lectura con candado** (`LOCK IN SHARE MODE`): en REPEATABLE READ una lectura normal usaría la
 *    instantánea tomada en la primera lectura de la transacción y no vería una reserva que otra transacción confirmó mientras
 *    esta esperaba el candado del aliado. La lectura con candado siempre ve lo último confirmado.
 * 4. Si hay empalme lanza `SlotTakenError` ANTES de escribir nada. (En MySQL una sentencia fallida no aborta la transacción, así
 *    que no se puede escribir primero y "dejar que falle" como en PostgreSQL.)
 *
 * El índice `bookings_ally_held_idx (ally_id, status, starts_at, ends_at)` hace barata la revisión.
 *
 * Efectos del candado que conviene saber: (a) cualquier INSERT en una tabla con llave foránea al aliado (una solicitud nueva,
 * una reseña, una liquidación…) toma un candado compartido de su fila y espera a que termine la transacción que tiene el del
 * aliado (es breve); (b) dos transacciones que se cruzan (una con la reserva bloqueada por `lockById` esperando al aliado y otra
 * con el aliado revisando esa reserva) terminan en deadlock: InnoDB aborta una y `UnitOfWork` la reintenta.
 *
 * ## Concurrencia optimista
 *
 * `update` escribe con `WHERE id = ? AND version = ?` y `version = version + 1`; si no toca ninguna fila lanza
 * `ConcurrencyError`. Como en PostgreSQL (donde el UPDATE sin filas no evaluaba la restricción), una versión vieja gana sobre el
 * empalme: si hay empalme pero la versión ya cambió, se lanza `ConcurrencyError`.
 */
final class MySqlBookingRepository implements BookingRepository
{
    /** Reintentos ante deadlock cuando el repositorio abre su propia transacción. */
    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(private readonly ConnectionInterface $db) {}

    public function findById(string $id): ?Booking
    {
        return $this->findOne($this->bookings()->where('id', $id));
    }

    public function findByFolio(string $folio): ?Booking
    {
        return $this->findOne($this->bookings()->where('folio', $folio));
    }

    public function lockById(string $id): ?Booking
    {
        return $this->findOne($this->bookings()->where('id', $id)->lockForUpdate());
    }

    public function lockByFolio(string $folio): ?Booking
    {
        return $this->findOne($this->bookings()->where('folio', $folio)->lockForUpdate());
    }

    public function insert(Booking $booking): Booking
    {
        return $this->inTransaction(function () use ($booking): Booking {
            if ($booking->isHoldingSlot()) {
                $this->lockAlly($booking->props->allyId);
                if ($this->overlapsHeldEvent($booking)) {
                    throw new SlotTakenError;
                }
            }

            $this->db->table('bookings')->insert([...BookingRowMapper::toRow($booking), 'version' => 1]);
            $selections = BookingRowMapper::selectionRows($booking);
            if ($selections !== []) {
                $this->db->table('booking_selections')->insert($selections);
            }

            return Booking::rehydrate($booking->props->with(['version' => 1]));
        });
    }

    public function update(Booking $booking): Booking
    {
        $id = $booking->id();
        $version = $booking->props->version;

        return $this->inTransaction(function () use ($booking, $id, $version): Booking {
            if ($booking->isHoldingSlot()) {
                $this->lockAlly($booking->props->allyId);
                if ($this->overlapsHeldEvent($booking)) {
                    throw $this->isStale($id, $version) ? new ConcurrencyError('booking', $id) : new SlotTakenError;
                }
            }

            // Ni el id, ni el folio, ni la fecha de creación cambian; las selecciones se fijan al crear la solicitud.
            $columns = BookingRowMapper::toRow($booking);
            unset($columns['id'], $columns['folio'], $columns['created_at']);

            $affected = $this->db->table('bookings')
                ->where('id', $id)
                ->where('version', $version)
                ->update([...$columns, 'version' => $version + 1]);
            if ($affected === 0) {
                throw new ConcurrencyError('booking', $id);
            }

            return Booking::rehydrate($booking->props->with(['version' => $version + 1]));
        });
    }

    public function heldEvents(string $allyId, DateTimeImmutable $from, DateTimeImmutable $to, ?string $excluding = null): array
    {
        $query = $this->heldBy($allyId, $from, $to)->select(['starts_at', 'ends_at'])->orderBy('starts_at');
        if ($excluding !== null) {
            $query->where('id', '<>', $excluding);
        }

        $events = [];
        foreach ($query->get() as $row) {
            $events[] = new HeldEvent(Sql::requireDate($row->starts_at), Sql::requireDate($row->ends_at));
        }

        return $events;
    }

    public function findOverdue(DateTimeImmutable $now, int $limit): array
    {
        $at = Sql::dateTime($now);

        return $this->findMany(
            $this->bookings()
                ->where(static function (Builder $q) use ($at): void {
                    $q->where(static fn (Builder $q) => $q
                        ->where('status', BookingStatus::Requested->value)
                        ->where('acceptance_deadline', '<', $at))
                        ->orWhere(static fn (Builder $q) => $q
                            ->where('status', BookingStatus::Accepted->value)
                            ->where('payment_deadline', '<', $at));
                })
                ->orderBy('created_at')
                ->orderBy('id')
                ->limit($limit),
        );
    }

    public function findFinished(DateTimeImmutable $now, int $limit): array
    {
        return $this->findMany(
            $this->bookings()
                ->where('status', BookingStatus::Confirmed->value)
                ->where('ends_at', '<=', Sql::dateTime($now))
                ->orderBy('ends_at')
                ->orderBy('id')
                ->limit($limit),
        );
    }

    public function findConfirmedStartingBetween(DateTimeImmutable $after, DateTimeImmutable $before, int $limit, int $offset = 0): array
    {
        return $this->findMany(
            $this->bookings()
                ->where('status', BookingStatus::Confirmed->value)
                ->where('starts_at', '>', Sql::dateTime($after))
                ->where('starts_at', '<=', Sql::dateTime($before))
                ->orderBy('starts_at')
                ->orderBy('id')
                ->limit($limit)
                ->offset($offset),
        );
    }

    // ---- Auxiliares ------------------------------------------------------------------------

    private function bookings(): Builder
    {
        return $this->db->table('bookings');
    }

    /** Reservas del aliado que apartan fecha y se traslapan con [from, to). */
    private function heldBy(string $allyId, DateTimeImmutable $from, DateTimeImmutable $to): Builder
    {
        return $this->bookings()
            ->where('ally_id', $allyId)
            ->whereIn('status', array_map(static fn (BookingStatus $s): string => $s->value, BookingStatus::slotHolding()))
            ->where('starts_at', '<', Sql::dateTime($to))
            ->where('ends_at', '>', Sql::dateTime($from));
    }

    /**
     * Ejecuta `$work` dentro de la transacción abierta o, si no hay ninguna, en una propia (con reintentos ante deadlock).
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function inTransaction(Closure $work): mixed
    {
        if ($this->db->transactionLevel() > 0) {
            return $work();
        }

        return $this->db->transaction(static fn (): mixed => $work(), self::TRANSACTION_ATTEMPTS);
    }

    /** Candado de la fila del aliado hasta que termine la transacción: serializa las escrituras que apartan su agenda. */
    private function lockAlly(string $allyId): void
    {
        $this->db->table('ally_profiles')->where('id', $allyId)->lockForUpdate()->value('id');
    }

    /** ¿Otra reserva del aliado aparta un horario que se empalma con esta? Lectura con candado: ve lo último confirmado. */
    private function overlapsHeldEvent(Booking $booking): bool
    {
        $p = $booking->props;

        // `value()` (SELECT … LIMIT 1 LOCK IN SHARE MODE) y no `exists()`: este último anida la lectura con candado en una
        // subconsulta, que no todas las versiones de MariaDB aceptan.
        return $this->heldBy($p->allyId, $p->startsAt, $p->endsAt)
            ->where('id', '<>', $p->id)
            ->sharedLock()
            ->value('id') !== null;
    }

    /** ¿La versión guardada ya no es la que trae la reserva? */
    private function isStale(string $id, int $version): bool
    {
        $current = $this->bookings()->where('id', $id)->sharedLock()->value('version');

        return $current === null || (int) $current !== $version;
    }

    private function findOne(Builder $query): ?Booking
    {
        return $this->findMany($query->limit(1))[0] ?? null;
    }

    /**
     * @return list<Booking>
     */
    private function findMany(Builder $query): array
    {
        return BookingRowMapper::hydrate($this->db, $query->get());
    }
}
