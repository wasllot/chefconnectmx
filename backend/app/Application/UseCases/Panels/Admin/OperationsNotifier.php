<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\ReadModels\Panels\UnconfirmedAttendance;

/** Avisos de operación al equipo de ChefConnectMX (buzón de soporte). Mejor esfuerzo: quien llama atrapa los fallos. */
interface OperationsNotifier
{
    /** El aliado no ha confirmado su asistencia y el evento empieza en `$alertHours` horas o menos. */
    public function attendanceUnconfirmed(UnconfirmedAttendance $booking, int $alertHours): void;
}
