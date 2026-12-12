<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\ConcurrencyError;
use App\Application\Errors\SlotTakenError;
use App\Domain\Booking\Booking;
use App\Domain\Catalog\HeldEvent;
use DateTimeImmutable;

/**
 * Persistencia del agregado `Booking`. Los ids son cadenas (UUID) y las fechas `DateTimeImmutable` en UTC.
 * Las búsquedas devuelven `null` o lista vacía si no hay coincidencias; solo se lanza ante fallos técnicos.
 */
interface BookingRepository
{
    public function findById(string $id): ?Booking;

    public function findByFolio(string $folio): ?Booking;

    /** Como `findById`, pero bloquea la fila hasta que termine la transacción (SELECT … FOR UPDATE). */
    public function lockById(string $id): ?Booking;

    public function lockByFolio(string $folio): ?Booking;

    /**
     * Inserta una reserva nueva y devuelve la versión persistida.
     *
     * @throws SlotTakenError si el estado de la reserva aparta la fecha y el horario del aliado ya no está libre
     */
    public function insert(Booking $booking): Booking;

    /**
     * Actualiza con control de concurrencia optimista (incrementa `version`) y devuelve la versión persistida.
     *
     * @throws ConcurrencyError si la versión cambió
     * @throws SlotTakenError si el horario ya no está libre (el estado resultante aparta la fecha y se empalma con otro evento)
     */
    public function update(Booking $booking): Booking;

    /**
     * Eventos que ocupan la agenda del aliado (estados que apartan la fecha) y se traslapan con [from, to).
     *
     * @param  ?string  $excluding  Id de una reserva a omitir (la que se está reprogramando).
     * @return list<HeldEvent>
     */
    public function heldEvents(string $allyId, DateTimeImmutable $from, DateTimeImmutable $to, ?string $excluding = null): array;

    /**
     * Solicitudes sin respuesta y aceptaciones sin pago cuyo plazo ya venció.
     *
     * @return list<Booking>
     */
    public function findOverdue(DateTimeImmutable $now, int $limit): array;

    /**
     * Reservas confirmadas cuyo servicio ya terminó.
     *
     * @return list<Booking>
     */
    public function findFinished(DateTimeImmutable $now, int $limit): array;

    /**
     * Reservas confirmadas que empiezan en (`$after`, `$before`], por fecha del servicio (para los recordatorios por tramo).
     *
     * @return list<Booking>
     */
    public function findConfirmedStartingBetween(DateTimeImmutable $after, DateTimeImmutable $before, int $limit, int $offset = 0): array;
}
