<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\UserRole;
use App\Domain\Shared\Locale;

/** Persona con sesión iniciada, con los datos de negocio de la tabla `users`. */
final readonly class SessionUser
{
    public function __construct(
        public string $id,
        public UserRole $role,
        public string $fullName,
        public string $email,
        public string $phone,
        public Locale $locale,
    ) {}
}
