<?php

declare(strict_types=1);

namespace App\Application\Ports;

use DateTimeImmutable;

/** Reloj inyectable: el dominio y los casos de uso nunca llaman a `new DateTimeImmutable()` directamente. */
interface Clock
{
    /** El instante actual, siempre en UTC. */
    public function now(): DateTimeImmutable;
}
