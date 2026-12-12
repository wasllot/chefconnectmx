<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

/** Calificación promedio de un aliado (solo para mostrar; no interviene en cálculos de dinero). */
final readonly class RatingSummary
{
    public function __construct(
        public float $average,
        public int $count,
    ) {}
}
