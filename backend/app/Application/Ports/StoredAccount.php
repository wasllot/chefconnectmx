<?php

declare(strict_types=1);

namespace App\Application\Ports;

use DateTimeImmutable;

/** Cuenta guardada: los datos de la sesión más la credencial y el estado de verificación del correo. */
final readonly class StoredAccount
{
    public function __construct(
        public SessionUser $user,
        public string $passwordHash,
        public ?DateTimeImmutable $emailVerifiedAt,
    ) {}

    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt !== null;
    }
}
