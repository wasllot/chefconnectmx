<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/** Tipos de reclamación (RF-12): incumplimiento, salud o daños. */
enum ClaimType: string
{
    case Noncompliance = 'noncompliance';
    case Health = 'health';
    case Damage = 'damage';
}
