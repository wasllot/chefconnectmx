<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;

final readonly class ArchivePackageInput
{
    public function __construct(
        public Actor $actor,
        public string $packageId,
    ) {}
}
