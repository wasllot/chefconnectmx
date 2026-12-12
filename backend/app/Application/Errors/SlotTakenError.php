<?php

declare(strict_types=1);

namespace App\Application\Errors;

use RuntimeException;

/** El repositorio rechazó la reserva porque el horario del aliado ya está apartado (empalme con otro evento). */
final class SlotTakenError extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('El horario del aliado ya está apartado');
    }
}
