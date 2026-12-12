<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use JsonSerializable;

/** Platillo (o bebida) elegido por el comensal en un tiempo "elige N" del paquete. */
final readonly class BookingSelection implements JsonSerializable
{
    public function __construct(
        public string $courseId,
        public string $dishId,
    ) {}

    /**
     * @return array{courseId: string, dishId: string}
     */
    public function jsonSerialize(): array
    {
        return ['courseId' => $this->courseId, 'dishId' => $this->dishId];
    }
}
