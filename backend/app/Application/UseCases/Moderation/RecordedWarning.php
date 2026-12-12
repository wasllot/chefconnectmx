<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

/**
 * Resultado de registrar un aviso por contratación externa. `removed` es lo que devuelve el TS (`{ removed }`); `warnings` (avisos
 * acumulados, contando este) lo agrega la API para el panel.
 */
final readonly class RecordedWarning
{
    public function __construct(
        public int $warnings,
        public bool $removed,
    ) {}
}
