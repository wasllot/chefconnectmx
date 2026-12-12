<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Un instante visto en la hora local de operación (México). Ver `MexicoTime::toLocalDateTime()`. */
final readonly class LocalDateTime
{
    public function __construct(
        /** Fecha local en formato YYYY-MM-DD. */
        public string $date,
        /** Día de la semana ISO: 1 = lunes … 7 = domingo. */
        public int $isoWeekday,
        /** Minutos transcurridos desde la medianoche local. */
        public int $minutesOfDay,
    ) {}
}
