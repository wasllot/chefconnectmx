<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Actor;

/** Ocultar o volver a mostrar un perfil (entrada de `SetAllyVisibility` en el TS). */
final readonly class SetAllyVisibilityInput
{
    public function __construct(
        public string $allyId,
        public bool $visible,
        public Actor $actor,
    ) {}
}
