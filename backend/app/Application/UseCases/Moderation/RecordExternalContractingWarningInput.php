<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Actor;

/** Aviso por contratar fuera de la plataforma (entrada de `RecordExternalContractingWarning` en el TS). */
final readonly class RecordExternalContractingWarningInput
{
    public function __construct(
        public string $allyId,
        public Actor $actor,
        public string $reason,
    ) {}
}
