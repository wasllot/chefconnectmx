<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Estado de una reclamación: abierta (retiene el pago al aliado) o resuelta por el administrador. */
enum ClaimStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
}
