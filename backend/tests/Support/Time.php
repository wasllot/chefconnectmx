<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use DateTimeZone;

/** "Ahora" fijo para pruebas deterministas y ayudas para construir fechas relativas. */
final class Time
{
    /** Domingo 10 de enero de 2027, 12:00 hora de México (18:00 UTC). */
    public const NOW = '2027-01-10T18:00:00.000Z';

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'));
    }

    public static function hoursFromNow(int|float $hours, ?DateTimeImmutable $from = null): DateTimeImmutable
    {
        return self::shift($from ?? self::now(), (int) round($hours * 3600));
    }

    public static function daysFromNow(int|float $days, ?DateTimeImmutable $from = null): DateTimeImmutable
    {
        return self::hoursFromNow($days * 24, $from);
    }

    private static function shift(DateTimeImmutable $base, int $seconds): DateTimeImmutable
    {
        return $base->setTimestamp($base->getTimestamp() + $seconds);
    }
}
