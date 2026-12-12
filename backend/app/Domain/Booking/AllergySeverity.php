<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Gravedad de las alergias declaradas (P-05): sin alergias, leve o alergia grave. */
enum AllergySeverity: string
{
    case None = 'none';
    case Mild = 'mild';
    case Severe = 'severe';
}
