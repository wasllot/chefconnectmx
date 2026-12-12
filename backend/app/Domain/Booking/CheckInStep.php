<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Pasos del check-in del aliado (A-04). `Attendance` (confirmar asistencia) es opcional y previo; los otros tres van en orden:
 * «Voy en camino» → «Inicié» → «Terminé».
 */
enum CheckInStep: string
{
    case Attendance = 'attendance';
    case OnTheWay = 'on_the_way';
    case Started = 'started';
    case Finished = 'finished';

    /** Propiedad de `BookingProps` donde se guarda la hora del paso. */
    public function property(): string
    {
        return match ($this) {
            self::Attendance => 'attendanceConfirmedAt',
            self::OnTheWay => 'onTheWayAt',
            self::Started => 'startedAt',
            self::Finished => 'finishedAt',
        };
    }

    /** Paso que debe estar marcado antes (null si no exige ninguno). */
    public function requires(): ?self
    {
        return match ($this) {
            self::Attendance, self::OnTheWay => null,
            self::Started => self::OnTheWay,
            self::Finished => self::Started,
        };
    }
}
