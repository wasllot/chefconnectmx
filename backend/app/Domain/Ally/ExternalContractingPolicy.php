<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Rules\BusinessRules;

/** Política por contratación fuera de la plataforma (`externalContractingConsequence` del TS). */
final class ExternalContractingPolicy
{
    /**
     * Contratación por fuera de la plataforma: primera falta, aviso; segunda, baja de la comunidad.
     * `$previousWarnings` es el número de avisos ya registrados antes de este.
     */
    public static function consequence(int $previousWarnings, BusinessRules $rules): ExternalContractingConsequence
    {
        return $previousWarnings + 1 >= $rules->ally->warningsBeforeRemoval
            ? ExternalContractingConsequence::Remove
            : ExternalContractingConsequence::Warn;
    }
}
