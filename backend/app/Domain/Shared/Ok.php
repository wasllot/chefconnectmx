<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Operación exitosa.
 *
 * @template-covariant T
 *
 * @extends Result<T>
 */
final readonly class Ok extends Result
{
    /**
     * @param  T  $value
     */
    public function __construct(public mixed $value) {}

    public function isOk(): bool
    {
        return true;
    }

    public function isErr(): bool
    {
        return false;
    }

    public function value(): mixed
    {
        return $this->value;
    }

    public function error(): DomainError
    {
        throw new InvariantError('Result::error() llamado sobre un Ok');
    }

    public function map(callable $fn): Result
    {
        return new Ok($fn($this->value));
    }

    public function unwrap(): mixed
    {
        return $this->value;
    }
}
