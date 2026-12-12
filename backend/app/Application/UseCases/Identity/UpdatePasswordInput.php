<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Actor;

final readonly class UpdatePasswordInput
{
    public function __construct(
        public Actor $actor,
        public string $newPassword,
        /** El token con el que llegó la petición: sigue vigente; los demás de la persona se revocan. */
        public ?string $currentAccessToken = null,
    ) {}
}
