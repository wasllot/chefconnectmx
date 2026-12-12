<?php

declare(strict_types=1);

namespace App\Application\Ports;

use DateTimeImmutable;

/**
 * Bitácora de recordatorios enviados por tramo (A-04): uno por reserva, tramo y fecha de inicio. Hace idempotente el envío
 * aunque dos procesos corran a la vez.
 */
interface ReminderLog
{
    /**
     * Aparta el envío del tramo: `true` solo la primera vez (quien lo aparta manda el correo); `false` si ya se había enviado.
     * También deja la hora en `bookings.reminder_sent_at` (informativo).
     */
    public function claim(string $bookingId, int $hoursBefore, DateTimeImmutable $startsAt, DateTimeImmutable $now): bool;

    /**
     * Tramos ya enviados para esa fecha de inicio, de mayor a menor.
     *
     * @return list<int>
     */
    public function sentTranches(string $bookingId, DateTimeImmutable $startsAt): array;
}
