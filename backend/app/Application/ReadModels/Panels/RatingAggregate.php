<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/** Calificación media y número de reseñas (media `null` si no hay ninguna). */
final readonly class RatingAggregate
{
    public function __construct(
        public ?float $average,
        public int $count,
    ) {}
}
