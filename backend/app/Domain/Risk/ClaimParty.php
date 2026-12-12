<?php

declare(strict_types=1);

namespace App\Domain\Risk;

/** Quién aportó un archivo de evidencia de una reclamación. */
enum ClaimParty: string
{
    case Diner = 'diner';
    case Ally = 'ally';
}
