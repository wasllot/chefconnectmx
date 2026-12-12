<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/** Un hecho de la línea de tiempo de una reserva (`kind`: `booking.accepted`, `payment`, `audit`…; ver docs/API-PANELS.md). */
final readonly class TimelineEvent
{
    /**
     * @param  array<string, mixed>  $detail  Datos serializables (el dinero ya en centavos y las fechas en ISO).
     */
    public function __construct(
        public DateTimeImmutable $at,
        public string $kind,
        public ?PersonRef $actor,
        public array $detail,
    ) {}
}
