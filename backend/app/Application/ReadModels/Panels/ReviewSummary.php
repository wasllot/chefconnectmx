<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/** Resumen de las reseñas VISIBLES de un aliado (lo que ve el público). */
final readonly class ReviewSummary
{
    /**
     * @param  array<int, int>  $distribution  Estrellas (1…5) → número de reseñas; siempre trae las cinco claves.
     */
    public function __construct(
        public ?float $average,
        public int $count,
        public array $distribution,
    ) {}
}
