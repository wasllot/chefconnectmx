<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

/** La zona de una reserva (`BookingView::$zone`). */
final readonly class BookingZoneRef
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
    ) {}
}
