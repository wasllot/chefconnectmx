<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\UserRole;
use DateTimeImmutable;

/**
 * Rol de las cuentas (puerto de escritura de "Usuarios y roles"). Su adaptador usa la MISMA conexión que la unidad de trabajo,
 * así que dentro de `UnitOfWork::run` participa de la transacción abierta (el candado de `lockRole` dura hasta el final).
 */
interface UserRoleStore
{
    /** Rol actual de la cuenta tomando su fila con candado (`FOR UPDATE`); `null` si no existe. */
    public function lockRole(string $userId): ?UserRole;

    public function updateRole(string $userId, UserRole $role, DateTimeImmutable $now): void;
}
