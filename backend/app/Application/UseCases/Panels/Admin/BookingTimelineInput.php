<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Actor;

final readonly class BookingTimelineInput
{
    public function __construct(
        public Actor $actor,
        /** Folio (`CCMX-…`) o UUID de la reserva. */
        public string $reference,
    ) {}
}
