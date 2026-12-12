<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Tramos de recordatorio antes del evento (A-04). El tramo vigente es el menor `h` con `inicio − ahora ≤ h`: si una reserva se
 * pagó tarde, los tramos más largos que ya pasaron no se mandan atrasados.
 */
final class ReminderSchedule
{
    /**
     * @param  list<int>  $reminderHours  Tramos en horas (cualquier orden).
     * @return ?int El tramo vigente, o `null` si el evento ya empezó o todavía no entra en ningún tramo.
     */
    public static function currentTranche(array $reminderHours, DateTimeImmutable $startsAt, DateTimeImmutable $now): ?int
    {
        if ($now >= $startsAt) {
            return null;
        }
        $remaining = MexicoTime::hoursBetween($now, $startsAt);
        $current = null;
        foreach ($reminderHours as $hours) {
            if ($remaining <= $hours && ($current === null || $hours < $current)) {
                $current = $hours;
            }
        }

        return $current;
    }

    /** @param  list<int>  $reminderHours */
    public static function longest(array $reminderHours): int
    {
        return $reminderHours === [] ? 0 : max($reminderHours);
    }
}
