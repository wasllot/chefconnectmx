<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Actor;

/** Petición al panel de un aliado: `allyId` solo lo usa el administrador; el periodo en fechas locales `YYYY-MM-DD`. */
final readonly class AllyPanelInput
{
    public function __construct(
        public Actor $actor,
        public ?string $allyId = null,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
