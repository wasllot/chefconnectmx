<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

/** Platillo guardado (`{ dishId }` del TS). */
final readonly class SavedDish
{
    public function __construct(public string $dishId) {}
}
