<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyBookingItem;
use App\Domain\Catalog\WeeklyWindow;

/** Calendario del aliado en un rango: reservas, horario semanal y fechas bloqueadas. */
final readonly class AllyCalendar
{
    /**
     * @param  list<AllyBookingItem>  $events
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates
     */
    public function __construct(
        public array $events,
        public array $windows,
        public array $blockedDates,
    ) {}
}
