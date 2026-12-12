<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;

final readonly class ArchiveDishInput
{
    public function __construct(
        public Actor $actor,
        public string $dishId,
    ) {}
}
