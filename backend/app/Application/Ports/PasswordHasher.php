<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Hash de contraseñas con sal (nunca se guarda ni se registra la contraseña en claro). */
interface PasswordHasher
{
    public function hash(string $password): string;

    /**
     * ¿La contraseña corresponde al hash? Con `$hash` null (la cuenta no existe) o con un valor que no es un hash, compara
     * contra un hash ficticio del mismo costo y devuelve false: el tiempo de respuesta no revela si el correo tiene cuenta.
     */
    public function verify(string $password, ?string $hash): bool;
}
