<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Catalog\MenuPackage;

/** Lo que necesita el caso de uso de reserva para validar una solicitud. */
final readonly class BookingContext
{
    public function __construct(
        public BookingContextAlly $ally,
        public MenuPackage $package,
    ) {}
}
