<?php

declare(strict_types=1);

namespace App\Application\UseCases\PayoutRisk;

use App\Application\Actor;

/** El administrador revisó al aliado y libera una retención (cambio de CLABE o velocidad). */
final readonly class ReleasePayoutHoldInput
{
    public function __construct(
        public string $holdId,
        public Actor $actor,
        public string $note,
    ) {}
}
