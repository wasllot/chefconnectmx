<?php

declare(strict_types=1);

namespace App\Domain\Risk;

use App\Domain\Rules\RiskRules;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Antifraude de la CLABE (M-06): un cambio de cuenta es la señal típica de una toma de cuenta. Funciones puras.
 *
 * - Registrar la PRIMERA CLABE (alta) o volver a capturar la misma no es un cambio: no retiene nada.
 * - Cambiarla retiene el siguiente pago `clabeChangeHoldHours` horas.
 * - Si en los últimos `clabeVelocityWindowDays` días hay más de `clabeVelocityMaxChanges` cambios (contando este), los pagos
 *   quedan bloqueados hasta que el administrador lo revise.
 */
final class ClabeChangePolicy
{
    /** Inicio de la ventana de la regla de velocidad. */
    public static function windowStart(DateTimeImmutable $now, RiskRules $rules): DateTimeImmutable
    {
        return MexicoTime::addDays($now, -$rules->clabeVelocityWindowDays);
    }

    /**
     * @param  bool  $isChange  ¿Reemplaza una CLABE distinta ya registrada?
     * @param  int  $previousChangesInWindow  Cambios anteriores dentro de la ventana (sin contar este).
     */
    public static function decide(bool $isChange, int $previousChangesInWindow, DateTimeImmutable $now, RiskRules $rules): ClabeChangeDecision
    {
        if (! $isChange) {
            return new ClabeChangeDecision(null, false, $previousChangesInWindow);
        }
        $changes = $previousChangesInWindow + 1;

        return new ClabeChangeDecision(
            holdUntil: MexicoTime::addHours($now, $rules->clabeChangeHoldHours),
            blockForReview: $changes > $rules->clabeVelocityMaxChanges,
            changesInWindow: $changes,
        );
    }

    /** Últimos 4 dígitos (lo único que se muestra o se guarda en claro de una CLABE). */
    public static function last4(string $clabe): string
    {
        return substr($clabe, -4);
    }

    /** Clave del banco: los 3 primeros dígitos de la CLABE (no identifica a la persona). */
    public static function bankCode(string $clabe): string
    {
        return substr($clabe, 0, 3);
    }
}
