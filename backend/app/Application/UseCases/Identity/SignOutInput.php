<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Actor;

final readonly class SignOutInput
{
    public function __construct(
        public Actor $actor,
        /** El token con el que llegó la petición (el que se revoca). */
        public string $accessToken,
    ) {}
}
