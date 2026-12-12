<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/** Consecuencia de contratar por fuera de la plataforma: aviso o baja de la comunidad. */
enum ExternalContractingConsequence: string
{
    case Warn = 'warn';
    case Remove = 'remove';
}
