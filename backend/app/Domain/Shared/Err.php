<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Operación fallida por una regla de negocio.
 *
 * @extends Result<never>
 */
final readonly class Err extends Result
{
    public function __construct(public DomainError $error) {}

    public function isOk(): bool
    {
        return false;
    }

    public function isErr(): bool
    {
        return true;
    }

    public function value(): never
    {
        throw new InvariantError(
            'Result::value() llamado sobre un Err: '.$this->error->getMessage(),
            ['error_code' => $this->error->errorCode->value],
        );
    }

    public function error(): DomainError
    {
        return $this->error;
    }

    public function map(callable $fn): Result
    {
        return $this;
    }

    public function unwrap(): never
    {
        throw $this->error;
    }
}
