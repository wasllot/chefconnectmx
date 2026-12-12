<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/** Utilidades numéricas con la semántica de JavaScript. */
final class Numbers
{
    /**
     * Si el número es un entero (`Number.isInteger`: `3` y `3.0` sí; `3.5`, `NAN` e `INF` no), lo devuelve como
     * `int`; si no, `null`. Sirve para validar datos que llegan sin tipo estricto (JSON) en reglas como
     * "número de invitados" o "calificación": la regla devuelve su error de negocio en vez de lanzar `TypeError`.
     */
    public static function integerOrNull(int|float $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (! is_finite($value) || $value !== floor($value) || abs($value) > 9_007_199_254_740_991.0) {
            return null;
        }

        return (int) $value;
    }
}
