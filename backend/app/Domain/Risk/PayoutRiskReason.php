<?php

declare(strict_types=1);

namespace App\Domain\Risk;

/** Causa del estado de pagos de un aliado. */
enum PayoutRiskReason: string
{
    /** Cambió la CLABE hace menos de lo que dura la retención. */
    case ClabeChange = 'clabe_change';
    /** Superó los cambios de CLABE permitidos en la ventana. */
    case Velocity = 'velocity';
    /** Su CLABE vigente está en la lista de bloqueo. */
    case Blocklist = 'blocklist';
}
