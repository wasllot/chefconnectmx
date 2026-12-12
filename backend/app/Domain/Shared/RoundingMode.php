<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Modo de redondeo de `Money::percentage()`. `Round` es "mitad hacia arriba" (half-up). */
enum RoundingMode: string
{
    case Floor = 'floor';
    case Round = 'round';
    case Ceil = 'ceil';
}
