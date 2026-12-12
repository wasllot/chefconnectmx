<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Panels;

use App\Application\UseCases\Panels\Admin\UserRoleStore;
use App\Application\UserRole;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Rol de las cuentas. Usa la conexión por defecto, la misma de `MySqlUnitOfWork`: dentro de `UnitOfWork::run` sus lecturas con
 * candado y su escritura forman parte de la transacción abierta. Es la única escritura del área de paneles.
 */
final class MySqlUserRoleStore implements UserRoleStore
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function lockRole(string $userId): ?UserRole
    {
        $role = $this->db->table('users')->where('id', $userId)->lockForUpdate()->value('role');

        return $role === null ? null : UserRole::from((string) $role);
    }

    public function updateRole(string $userId, UserRole $role, DateTimeImmutable $now): void
    {
        $this->db->table('users')->where('id', $userId)->update([
            'role' => $role->value,
            'updated_at' => Sql::dateTime($now),
        ]);
    }
}
