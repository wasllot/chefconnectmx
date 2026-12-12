<?php

declare(strict_types=1);

namespace App\Application\Ports;

use DateTimeImmutable;

/**
 * Cuentas de usuario con su contraseña (hash). Antes la identidad vivía en Supabase Auth (`auth.users`); ahora la tabla `users`
 * guarda los datos de negocio y la credencial. Los correos se comparan sin distinguir mayúsculas.
 */
interface AccountRepository
{
    /** La cuenta con ese correo (sin distinguir mayúsculas), o null si no existe. */
    public function findByEmail(string $email): ?StoredAccount;

    public function findById(string $id): ?StoredAccount;

    /**
     * Crea la cuenta. Devuelve false si el correo ya está registrado (el índice único lo decide aunque dos registros
     * lleguen a la vez).
     */
    public function create(NewAccount $account): bool;

    public function updatePassword(string $userId, string $passwordHash, DateTimeImmutable $at): void;

    /** Marca el correo como verificado (si ya lo estaba, conserva la fecha original). */
    public function markEmailVerified(string $userId, DateTimeImmutable $at): void;
}
