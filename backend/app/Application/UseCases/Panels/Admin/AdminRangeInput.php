<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Actor;

/** Petición del administrador acotada a un periodo (fechas locales `YYYY-MM-DD`; `null` = el de omisión). */
final readonly class AdminRangeInput
{
    public function __construct(
        public Actor $actor,
        public ?string $from = null,
        public ?string $to = null,
    ) {}
}
