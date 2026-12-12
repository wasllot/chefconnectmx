<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use RuntimeException;

/**
 * Error de dominio. Se devuelve como valor dentro de un `Result` para fallos esperados y se lanza
 * únicamente para violaciones de invariantes (bugs) o fallos técnicos.
 *
 * El código de negocio vive en `errorCode` (no en `code`, que es la propiedad entera de `Exception`).
 * Si no se da mensaje, se usa el valor del código.
 */
class DomainError extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        ?string $message = null,
        public readonly array $details = [],
    ) {
        parent::__construct($message ?? $errorCode->value);
    }
}
