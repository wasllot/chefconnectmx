<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Lectura de los datos de negocio de un usuario. */
interface UserDirectory
{
    public function findById(string $id): ?SessionUser;
}
