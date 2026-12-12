<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\UserRole;

/** Resultado de un cambio de rol (`previousRole === role` si no cambió nada). */
final readonly class RoleChange
{
    public function __construct(
        public string $userId,
        public UserRole $role,
        public UserRole $previousRole,
    ) {}
}
