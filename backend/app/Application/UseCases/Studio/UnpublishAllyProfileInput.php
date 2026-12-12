<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;

final readonly class UnpublishAllyProfileInput
{
    public function __construct(public Actor $actor) {}
}
