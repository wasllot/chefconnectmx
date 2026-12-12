<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Application\UserRole;

/** Una persona que actuó (bitácora, línea de tiempo): `Actor` del contrato de paneles. */
final readonly class PersonRef
{
    public function __construct(
        public string $id,
        public string $fullName,
        public UserRole $role,
    ) {}
}
