<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

/** Un punto de la serie: inicio local del periodo (`YYYY-MM-DD`) y su valor (conteo o centavos). */
final readonly class SeriesPoint
{
    public function __construct(
        public string $bucket,
        public int $value,
    ) {}
}
