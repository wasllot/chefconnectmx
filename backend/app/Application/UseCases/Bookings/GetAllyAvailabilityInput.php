<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

/** Disponibilidad pública de un aliado en un periodo de fechas locales (`YYYY-MM-DD`, ambas opcionales). */
final readonly class GetAllyAvailabilityInput
{
    public function __construct(
        public string $allyId,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
