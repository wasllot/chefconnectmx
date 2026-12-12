<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Resultado explícito de una operación que puede fallar por reglas de negocio.
 *
 * Es un tipo suma cerrado: solo existen `Ok` (con `value`) y `Err` (con `error`). Los fallos esperados
 * se devuelven; solo se lanza ante bugs (`InvariantError`) o fallos técnicos.
 *
 * Dentro del dominio conviene leer con `value()` / `error()` (métodos tipados) después de comprobar
 * `isOk()` / `isErr()`; las propiedades públicas `Ok::$value` y `Err::$error` existen para quien ya
 * tiene la subclase concreta.
 *
 * @template-covariant T
 */
abstract readonly class Result
{
    /**
     * @template V
     *
     * @param  V  $value
     * @return Ok<V>
     */
    public static function ok(mixed $value = null): Ok
    {
        return new Ok($value);
    }

    public static function err(DomainError $error): Err
    {
        return new Err($error);
    }

    /**
     * Atajo para `Result::err(new DomainError(...))`.
     *
     * @param  array<string, mixed>  $details
     */
    public static function fail(ErrorCode $code, ?string $message = null, array $details = []): Err
    {
        return new Err(new DomainError($code, $message, $details));
    }

    /**
     * @phpstan-assert-if-true Ok<T> $this
     *
     * @phpstan-assert-if-false Err $this
     */
    abstract public function isOk(): bool;

    /**
     * @phpstan-assert-if-true Err $this
     *
     * @phpstan-assert-if-false Ok<T> $this
     */
    abstract public function isErr(): bool;

    /**
     * El valor de un `Ok`. Lanza `InvariantError` si es un `Err` (leerlo sin comprobar es un bug).
     *
     * @return T
     */
    abstract public function value(): mixed;

    /**
     * El error de un `Err`. Lanza `InvariantError` si es un `Ok`.
     */
    abstract public function error(): DomainError;

    /**
     * Transforma el valor de un `Ok`; un `Err` pasa intacto.
     *
     * @template U
     *
     * @param  callable(T): U  $fn
     * @return Result<U>
     */
    abstract public function map(callable $fn): Result;

    /**
     * Devuelve el valor o lanza el `DomainError` original. Solo para pruebas y código donde el fallo es un bug.
     *
     * @return T
     */
    abstract public function unwrap(): mixed;
}
