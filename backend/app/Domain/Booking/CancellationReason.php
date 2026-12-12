<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Motivo de la cancelación: la fuerza mayor no cancela, concede reprogramar sin costo. */
enum CancellationReason: string
{
    case Standard = 'standard';
    case ForceMajeure = 'force_majeure';
}
