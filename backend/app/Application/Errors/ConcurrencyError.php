<?php

declare(strict_types=1);

namespace App\Application\Errors;

use RuntimeException;

/** Otro proceso modificó la misma fila entre la lectura y la escritura (control optimista por `version`). */
final class ConcurrencyError extends RuntimeException
{
    public function __construct(string $entity, string $id)
    {
        parent::__construct("Conflicto de concurrencia al actualizar {$entity} {$id}");
    }
}
