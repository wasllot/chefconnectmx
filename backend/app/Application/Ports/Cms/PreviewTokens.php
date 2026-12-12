<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use DateTimeImmutable;

/** Tokens firmados y de vida corta (≤ 30 min) para ver borradores en el front con Draft Mode. */
interface PreviewTokens
{
    public function issue(PreviewGrant $grant): string;

    /** El permiso del token, o null si la firma no es válida o ya venció. */
    public function verify(string $token, DateTimeImmutable $now): ?PreviewGrant;
}
