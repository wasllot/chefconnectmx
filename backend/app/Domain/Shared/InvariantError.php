<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Violación de una invariante: indica un error de programación, no un caso de negocio.
 * Código fijo `invariant_violation`.
 */
class InvariantError extends DomainError
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(string $message, array $details = [])
    {
        parent::__construct(ErrorCode::InvariantViolation, $message, $details);
    }
}
