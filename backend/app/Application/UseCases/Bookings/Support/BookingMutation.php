<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings\Support;

use App\Application\Errors\ConcurrencyError;
use App\Application\Errors\SlotTakenError;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Booking\Booking;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Ejecuta una transición sobre una reserva bloqueada (SELECT … FOR UPDATE) dentro de una transacción: lee, aplica la regla de
 * dominio y guarda (`mutateBooking` de `use-cases/shared.ts`). Evita que dos procesos (p. ej. la tarea de vencimientos y el
 * webhook de pago) pisen la misma reserva.
 */
final class BookingMutation
{
    /**
     * @param  callable(Booking): Result<Booking>  $transition  La regla de dominio (`$booking->accept(...)`, `->expire(...)`…).
     * @return Result<Booking> La reserva ya guardada, `not_found` si no existe o el error que devolvió la transición.
     *
     * @throws SlotTakenError si el estado resultante aparta una fecha que ya está ocupada
     * @throws ConcurrencyError si otro proceso cambió la reserva entre la lectura y la escritura
     */
    public static function apply(UnitOfWork $uow, string $bookingId, callable $transition): Result
    {
        return $uow->run(static function (Repositories $repositories) use ($bookingId, $transition): Result {
            $booking = $repositories->bookings->lockById($bookingId);
            if ($booking === null) {
                return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
            }

            $next = $transition($booking);
            if ($next->isErr()) {
                return $next;
            }

            return Result::ok($repositories->bookings->update($next->value()));
        });
    }
}
