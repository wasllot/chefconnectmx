<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/** Horario semanal ya validado y normalizado (ventanas ordenadas, fechas bloqueadas sin repetir y ordenadas). */
final readonly class AvailabilitySchedule
{
    /**
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates
     */
    public function __construct(
        public array $windows,
        public array $blockedDates,
    ) {}
}
