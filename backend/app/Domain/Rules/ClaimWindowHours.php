<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/** Horas tras terminar el servicio durante las cuales se puede reclamar, según el tipo de reclamo (RF-12). */
final readonly class ClaimWindowHours
{
    public function __construct(
        public int $noncompliance = 1,
        public int $health = 24,
        public int $damage = 24,
    ) {}
}
