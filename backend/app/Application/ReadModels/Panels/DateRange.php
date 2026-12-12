<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Periodo de un panel en fechas LOCALES de México (`YYYY-MM-DD`, ambas inclusivas). El intervalo real es
 * `[from 00:00, to + 1 día 00:00)` en `America/Mexico_City`, expresado en UTC (`start`, `end`).
 */
final readonly class DateRange
{
    /** Rango más largo que acepta un panel (dos años). */
    public const MAX_DAYS = 731;

    private function __construct(
        public string $from,
        public string $to,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {}

    /**
     * Valida y construye el periodo. Fechas inexistentes, `to` antes que `from` o más de `$maxDays` días → `validation_failed`.
     *
     * @return Result<DateRange>
     */
    public static function fromLocalDates(string $from, string $to, int $maxDays = self::MAX_DAYS): Result
    {
        $start = MexicoTime::fromLocalDateTime($from, '00:00');
        $endDate = self::shiftDate($to, 1);
        $end = $endDate === null ? null : MexicoTime::fromLocalDateTime($endDate, '00:00');
        if ($start === null || $end === null) {
            return Result::fail(ErrorCode::ValidationFailed, 'Fecha inválida', ['fields' => ['from' => ['Fecha inválida']]]);
        }
        if ($to < $from) {
            return Result::fail(
                ErrorCode::ValidationFailed,
                'El periodo termina antes de empezar',
                ['fields' => ['to' => ['Debe ser igual o posterior a from']]],
            );
        }
        if (self::daysInclusive($from, $to) > $maxDays) {
            return Result::fail(
                ErrorCode::ValidationFailed,
                "El periodo no puede pasar de {$maxDays} días",
                ['fields' => ['to' => ["Máximo {$maxDays} días"]]],
            );
        }

        return Result::ok(new self($from, $to, $start, $end));
    }

    /**
     * El periodo de `$from`/`$to`; lo que falte se completa con los últimos `$defaultDays` días locales que terminan hoy (o en `$to`).
     *
     * @return Result<DateRange>
     */
    public static function resolve(
        ?string $from,
        ?string $to,
        DateTimeImmutable $now,
        int $defaultDays,
        int $maxDays = self::MAX_DAYS,
    ): Result {
        $to ??= MexicoTime::toLocalDateTime($now)->date;
        $from ??= self::shiftDate($to, -($defaultDays - 1)) ?? $to;

        return self::fromLocalDates($from, $to, $maxDays);
    }

    /** Días que abarca (inclusivo). */
    public function days(): int
    {
        return self::daysInclusive($this->from, $this->to);
    }

    /** Periodo inmediatamente anterior de la misma duración. */
    public function previous(): self
    {
        $to = self::shiftDate($this->from, -1) ?? $this->from;
        $from = self::shiftDate($to, -($this->days() - 1)) ?? $to;

        return self::fromLocalDates($from, $to, PHP_INT_MAX)->value();
    }

    /** ¿La fecha local `YYYY-MM-DD` cae dentro del periodo? */
    public function containsDate(string $date): bool
    {
        return $date >= $this->from && $date <= $this->to;
    }

    /** Suma días de calendario a una fecha `YYYY-MM-DD` (aritmética de calendario pura, sin zona horaria); `null` si no es fecha. */
    public static function shiftDate(string $date, int $days): ?string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            return null;
        }

        return $parsed->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    private static function daysInclusive(string $from, string $to): int
    {
        $utc = new DateTimeZone('UTC');
        $a = DateTimeImmutable::createFromFormat('!Y-m-d', $from, $utc);
        $b = DateTimeImmutable::createFromFormat('!Y-m-d', $to, $utc);
        if ($a === false || $b === false) {
            return 0;
        }

        return intdiv($b->getTimestamp() - $a->getTimestamp(), 86_400) + 1;
    }
}
