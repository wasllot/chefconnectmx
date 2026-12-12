<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Actor;
use App\Application\UserRole;

final readonly class ChangeUserRoleInput
{
    public function __construct(
        public Actor $actor,
        public string $userId,
        public UserRole $role,
    ) {}
}
