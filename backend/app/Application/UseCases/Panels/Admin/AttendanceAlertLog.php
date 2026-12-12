<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use DateTimeImmutable;

/**
 * Bitácora de avisos al equipo por asistencia sin confirmar: uno por reserva y fecha de inicio. Hace idempotente el correo aunque
 * dos procesos corran a la vez.
 */
interface AttendanceAlertLog
{
    /** Aparta el aviso: `true` solo la primera vez (quien lo aparta manda el correo); `false` si ya se había mandado. */
    public function claim(string $bookingId, DateTimeImmutable $startsAt, DateTimeImmutable $now): bool;
}
