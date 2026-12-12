<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\SessionUser;
use App\Application\Ports\UserDirectory;
use App\Application\UserRole;
use App\Domain\Shared\Locale;
use Illuminate\Database\ConnectionInterface;

/** Datos de negocio de un usuario (equivale a `postgres-user-directory.ts`). */
final class MySqlUserDirectory implements UserDirectory
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function findById(string $id): ?SessionUser
    {
        $row = $this->db->table('users')
            ->select(['id', 'role', 'full_name', 'email', 'phone', 'locale'])
            ->where('id', $id)
            ->first();

        return $row === null ? null : new SessionUser(
            id: (string) $row->id,
            role: UserRole::from((string) $row->role),
            fullName: (string) $row->full_name,
            email: (string) $row->email,
            phone: (string) $row->phone,
            locale: Locale::from((string) $row->locale),
        );
    }
}
