<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\ReadModels\Panels\DateRange;
use DateTimeImmutable;
use DateTimeZone;

/** Tamaño de cada punto de una serie de tiempo. Los periodos son de calendario LOCAL (México); la semana empieza en lunes. */
enum Granularity: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';

    /** Fecha local (`YYYY-MM-DD`) del inicio del periodo que contiene `$date` (semana = su lunes; mes = día 1). */
    public function bucketOf(string $date): string
    {
        return match ($this) {
            self::Day => $date,
            self::Week => DateRange::shiftDate($date, -((int) self::parse($date)->format('N') - 1)) ?? $date,
            self::Month => substr($date, 0, 7).'-01',
        };
    }

    /**
     * Todos los periodos que tocan el rango, en orden.
     *
     * @return list<string>
     */
    public function bucketsOf(DateRange $range): array
    {
        $buckets = [];
        $current = $this->bucketOf($range->from);
        $last = $this->bucketOf($range->to);
        while ($current <= $last) {
            $buckets[] = $current;
            $current = match ($this) {
                self::Day => DateRange::shiftDate($current, 1) ?? $last.'~',
                self::Week => DateRange::shiftDate($current, 7) ?? $last.'~',
                self::Month => self::parse($current)->modify('first day of next month')->format('Y-m-d'),
            };
        }

        return $buckets;
    }

    private static function parse(string $date): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC')) ?: new DateTimeImmutable('@0');
    }
}
