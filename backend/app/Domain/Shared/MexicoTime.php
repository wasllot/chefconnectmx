<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Aritmética de fechas y hora local de operación (equivale a `shared/time.ts`).
 *
 * Dentro del dominio todos los instantes son `DateTimeImmutable` en UTC. La hora local es la del centro
 * de México (Puerto Vallarta, Bahía de Banderas): `America/Mexico_City`. México eliminó el horario de
 * verano en 2022, así que el desfase vigente es fijo (UTC−6); la conversión se apoya en la base de zonas
 * horarias de PHP (hay una prueba "canario" que falla si el servidor tuviera una base anterior a 2022).
 * Si algún día se agregan otras zonas horarias, esta es la única clase que cambia.
 *
 * Los cálculos con horas fraccionarias se hacen en microsegundos enteros (sin errores de coma flotante
 * acumulados) y se redondean al microsegundo más cercano.
 */
final class MexicoTime
{
    public const TIME_ZONE = 'America/Mexico_City';

    /** Desfase vigente respecto a UTC (informativo: la conversión usa `TIME_ZONE`). */
    public const UTC_OFFSET_MINUTES = -6 * 60;

    public const MS_PER_HOUR = 3_600_000;

    public const MS_PER_DAY = 24 * self::MS_PER_HOUR;

    private const MICROS_PER_MS = 1_000;

    private const MICROS_PER_SECOND = 1_000_000;

    private const MICROS_PER_MINUTE = 60 * self::MICROS_PER_SECOND;

    private const MICROS_PER_HOUR = self::MS_PER_HOUR * self::MICROS_PER_MS;

    private const MICROS_PER_DAY = self::MS_PER_DAY * self::MICROS_PER_MS;

    public static function utc(): DateTimeZone
    {
        return new DateTimeZone('UTC');
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::TIME_ZONE);
    }

    /** Instante UTC a partir de milisegundos desde la época Unix (el `new Date(ms)` de JavaScript). */
    public static function fromMillis(int $millis): DateTimeImmutable
    {
        return self::fromEpochMicros($millis * self::MICROS_PER_MS);
    }

    /** Milisegundos desde la época Unix (el `getTime()` de JavaScript; trunca los microsegundos). */
    public static function toMillis(DateTimeImmutable $date): int
    {
        return intdiv(self::epochMicros($date), self::MICROS_PER_MS);
    }

    public static function addHours(DateTimeImmutable $date, int|float $hours): DateTimeImmutable
    {
        return self::shift($date, $hours, self::MICROS_PER_HOUR);
    }

    public static function addDays(DateTimeImmutable $date, int|float $days): DateTimeImmutable
    {
        return self::shift($date, $days, self::MICROS_PER_DAY);
    }

    public static function addMinutes(DateTimeImmutable $date, int|float $minutes): DateTimeImmutable
    {
        return self::shift($date, $minutes, self::MICROS_PER_MINUTE);
    }

    public static function addMilliseconds(DateTimeImmutable $date, int $millis): DateTimeImmutable
    {
        return self::fromEpochMicros(self::epochMicros($date) + $millis * self::MICROS_PER_MS);
    }

    /** Horas (fraccionarias) desde `$from` hasta `$to`; negativo si `$to` ya pasó. */
    public static function hoursBetween(DateTimeImmutable $from, DateTimeImmutable $to): float
    {
        return (self::epochMicros($to) - self::epochMicros($from)) / self::MICROS_PER_HOUR;
    }

    public static function daysBetween(DateTimeImmutable $from, DateTimeImmutable $to): float
    {
        return (self::epochMicros($to) - self::epochMicros($from)) / self::MICROS_PER_DAY;
    }

    /**
     * Suma meses de calendario en UTC (se ajusta al último día si el mes destino es más corto);
     * conserva la hora del día.
     */
    public static function addMonths(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $utc = $date->setTimezone(self::utc());
        $day = (int) $utc->format('j');
        $monthIndex = (int) $utc->format('Y') * 12 + ((int) $utc->format('n') - 1) + $months;

        $year = intdiv($monthIndex, 12);
        $month = $monthIndex % 12;
        if ($month < 0) {
            $month += 12;
            $year--;
        }
        $month++;

        $lastDay = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), self::utc()))->format('t');

        return $utc->setDate($year, $month, min($day, $lastDay));
    }

    /** El instante visto en hora local de México: fecha, día ISO de la semana y minutos desde la medianoche. */
    public static function toLocalDateTime(DateTimeImmutable $instant): LocalDateTime
    {
        $local = $instant->setTimezone(self::zone());

        return new LocalDateTime(
            date: $local->format('Y-m-d'),
            isoWeekday: (int) $local->format('N'),
            minutesOfDay: (int) $local->format('G') * 60 + (int) $local->format('i'),
        );
    }

    /** Convierte fecha ("YYYY-MM-DD") y hora ("HH:mm") locales a un instante UTC; `null` si no existen. */
    public static function fromLocalDateTime(string $date, string $time): ?DateTimeImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $dateMatch) !== 1) {
            return null;
        }
        if (preg_match('/^(\d{2}):(\d{2})$/D', $time, $timeMatch) !== 1) {
            return null;
        }

        [$year, $month, $day] = [(int) $dateMatch[1], (int) $dateMatch[2], (int) $dateMatch[3]];
        [$hour, $minute] = [(int) $timeMatch[1], (int) $timeMatch[2]];
        if ($hour > 23 || $minute > 59) {
            return null;
        }
        // Rechaza fechas inexistentes (p. ej. 2027-02-31). Los años 0–99 tampoco se aceptan (el TS los
        // rechazaba porque `Date.UTC` los reinterpreta como 19xx).
        if ($year < 100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        $local = new DateTimeImmutable(
            sprintf('%04d-%02d-%02d %02d:%02d:00', $year, $month, $day, $hour, $minute),
            self::zone(),
        );
        $instant = $local->setTimezone(self::utc());

        // Misma comprobación del TS: si la fecha local de ida y vuelta cambia, el dato era inválido.
        return self::toLocalDateTime($instant)->date === $date ? $instant : null;
    }

    /** Inicio (lunes 00:00 local, en UTC) de la semana ISO que contiene `$instant`. */
    public static function startOfLocalWeek(DateTimeImmutable $instant): DateTimeImmutable
    {
        $local = $instant->setTimezone(self::zone());
        $daysSinceMonday = (int) $local->format('N') - 1;

        return $local
            ->setTime(0, 0)
            ->modify(sprintf('-%d days', $daysSinceMonday))
            ->setTimezone(self::utc());
    }

    /** Microsegundos desde la época Unix. */
    public static function epochMicros(DateTimeImmutable $date): int
    {
        return (int) $date->format('U') * self::MICROS_PER_SECOND + (int) $date->format('u');
    }

    private static function shift(DateTimeImmutable $date, int|float $amount, int $microsPerUnit): DateTimeImmutable
    {
        $delta = is_int($amount) ? $amount * $microsPerUnit : (int) round($amount * $microsPerUnit);

        return self::fromEpochMicros(self::epochMicros($date) + $delta);
    }

    private static function fromEpochMicros(int $micros): DateTimeImmutable
    {
        $seconds = intdiv($micros, self::MICROS_PER_SECOND);
        $remainder = $micros % self::MICROS_PER_SECOND;
        if ($remainder < 0) {
            $remainder += self::MICROS_PER_SECOND;
            $seconds--;
        }

        $date = DateTimeImmutable::createFromFormat('U.u', sprintf('%d.%06d', $seconds, $remainder));
        if ($date === false) {
            throw new InvariantError('Instante fuera de rango', ['micros' => $micros]);
        }

        return $date->setTimezone(self::utc());
    }
}
