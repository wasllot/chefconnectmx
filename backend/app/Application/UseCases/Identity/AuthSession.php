<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Application\Ports\SessionUser;

/** Sesión recién abierta: el token de acceso (en claro, solo esta vez) y la persona. */
final readonly class AuthSession
{
    public function __construct(
        public string $token,
        public SessionUser $user,
    ) {}
}
