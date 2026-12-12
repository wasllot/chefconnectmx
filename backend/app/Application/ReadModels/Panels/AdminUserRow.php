<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Application\UserRole;
use DateTimeImmutable;

/** Fila de la tabla de usuarios y roles. */
final readonly class AdminUserRow
{
    public function __construct(
        public string $id,
        public string $fullName,
        public string $email,
        public string $phone,
        public UserRole $role,
        public string $locale,
        public bool $emailVerified,
        public DateTimeImmutable $createdAt,
        public ?string $allyId,
        /** Reservas que hizo como comensal. */
        public int $bookings,
    ) {}
}
