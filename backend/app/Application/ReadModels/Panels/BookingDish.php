<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Shared\LocalizedText;

/** Un platillo que eligió el comensal, con el tiempo del menú al que pertenece (A-02). */
final readonly class BookingDish
{
    public function __construct(
        public LocalizedText $courseName,
        public LocalizedText $dishName,
    ) {}
}
