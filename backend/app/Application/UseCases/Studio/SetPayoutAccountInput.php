<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;

final readonly class SetPayoutAccountInput
{
    /**
     * @param  string  $clabe  Tal como la capturó el aliado (acepta espacios y guiones).
     */
    public function __construct(
        public Actor $actor,
        public string $clabe,
    ) {}
}
