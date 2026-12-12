<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Domain\Catalog\HeldEvent;
use App\Domain\Catalog\WeeklyWindow;
use DateTimeImmutable;

/**
 * Lo que el formulario de reserva necesita para mostrar qué días y horarios atiende el aliado (docs/API-F5-OPERACION.md). Sin
 * datos personales: los eventos ocupados son solo horarios.
 */
final readonly class AllyAvailability
{
    /**
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates  Fechas locales bloqueadas dentro del periodo.
     * @param  list<HeldEvent>  $busy  Eventos que apartan la agenda y se empalman con el periodo.
     * @param  list<string>  $fullWeeks  Lunes (fecha local) de las semanas que ya llegaron al máximo de eventos.
     */
    public function __construct(
        public string $allyId,
        public string $from,
        public string $to,
        public DateTimeImmutable $earliestStartsAt,
        public int $maxEventsPerWeek,
        public array $windows,
        public array $blockedDates,
        public array $busy,
        public array $fullWeeks,
    ) {}
}
