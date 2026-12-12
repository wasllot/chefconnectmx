<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\UserRole;
use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Datos de una cuenta nueva. Las versiones de los textos legales aceptados y cuándo se aceptaron (RF-21) van con la cuenta. */
final readonly class NewAccount
{
    public function __construct(
        public string $id,
        public UserRole $role,
        public string $fullName,
        /** Ya normalizado (sin espacios, en minúsculas). */
        public string $email,
        public string $phone,
        public string $passwordHash,
        public Locale $locale,
        public string $termsVersion,
        public DateTimeImmutable $termsAcceptedAt,
        public string $privacyVersion,
        public DateTimeImmutable $privacyAcceptedAt,
        public DateTimeImmutable $createdAt,
    ) {}
}
