<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\LocalizedText;

/** El paquete contratado en una reserva (`BookingView::$package`). */
final readonly class BookingPackageRef
{
    public function __construct(
        public string $id,
        public LocalizedText $name,
    ) {}
}
