<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/** Horario de trabajo del aliado: ventanas semanales, fechas bloqueadas y máximo de eventos por semana. */
final readonly class AvailabilityProfile
{
    /**
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates  Fechas locales bloqueadas (YYYY-MM-DD).
     */
    public function __construct(
        public array $windows,
        public array $blockedDates,
        public int $maxEventsPerWeek,
    ) {}
}
