<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/** Rango entero cerrado `[min, max]` (p. ej. paquetes activos por aliado, palabras de la biografía). */
final readonly class IntRange
{
    public function __construct(
        public int $min,
        public int $max,
    ) {}

    public function contains(int $value): bool
    {
        return $value >= $this->min && $value <= $this->max;
    }
}
