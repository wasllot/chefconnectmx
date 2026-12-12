<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

/** Resultado de comparar un precio con el rango sugerido. Es informativo: nunca bloquea nada. */
enum GuidelineVerdict: string
{
    case Below = 'below';
    case Within = 'within';
    case Above = 'above';
}
