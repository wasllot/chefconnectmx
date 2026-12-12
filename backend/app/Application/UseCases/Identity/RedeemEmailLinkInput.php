<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

final readonly class RedeemEmailLinkInput
{
    public function __construct(
        /** El código del enlace (`?code=` de `/auth/callback`). */
        public string $code,
    ) {}
}
