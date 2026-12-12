<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Quién ejecuta una acción. La autorización se decide en los casos de uso, no en la UI ni en el controlador. */
final readonly class Actor
{
    public function __construct(
        public string $userId,
        public UserRole $role,
    ) {}

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** @return Result<null> */
    public function requireAdmin(): Result
    {
        return $this->isAdmin()
            ? Result::ok(null)
            : Result::fail(ErrorCode::Forbidden, 'Solo el administrador puede hacer esto');
    }
}
