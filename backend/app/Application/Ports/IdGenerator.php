<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface IdGenerator
{
    /** UUID (v7: ordenado en el tiempo, bueno para las llaves primarias de InnoDB). */
    public function uuid(): string;

    /** Folio legible de una reserva, p. ej. "CCMX-7K3Q9P2D". */
    public function folio(): string;
}
