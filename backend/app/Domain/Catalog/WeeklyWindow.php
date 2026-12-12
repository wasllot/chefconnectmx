<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use JsonSerializable;

/** Ventana semanal en la que el aliado trabaja (hora local; lunes = 1 … domingo = 7; minutos desde la medianoche). */
final readonly class WeeklyWindow implements JsonSerializable
{
    public function __construct(
        public int $isoWeekday,
        public int $startMinute,
        public int $endMinute,
    ) {}

    /**
     * @return array{isoWeekday: int, startMinute: int, endMinute: int}
     */
    public function jsonSerialize(): array
    {
        return [
            'isoWeekday' => $this->isoWeekday,
            'startMinute' => $this->startMinute,
            'endMinute' => $this->endMinute,
        ];
    }
}
