<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Http\Support\ErrorStatus;
use Illuminate\Http\JsonResponse;

/**
 * Sobre JSON de la API: éxito `{ "data": … }`, error `{ "error": { "code", "message", "details" } }`.
 * Los códigos de error de negocio son los de `ErrorCode`; los de transporte (`unauthenticated`, `validation_failed`,
 * `too_many_requests`, `server_error`) los emite el manejador de excepciones de `bootstrap/app.php`.
 */
final class ApiResponse
{
    public static function data(mixed $data, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status);
    }

    public static function noContent(): JsonResponse
    {
        return new JsonResponse(['data' => null], 200);
    }

    /** @param array<string, mixed> $details */
    public static function error(string $code, string $message, array $details = [], int $status = 422): JsonResponse
    {
        return new JsonResponse([
            'error' => [
                'code' => $code,
                'message' => $message,
                // `{}` y no `[]` cuando está vacío: el cliente siempre recibe un objeto.
                'details' => (object) $details,
            ],
        ], $status);
    }

    public static function domainError(DomainError $error): JsonResponse
    {
        return self::error($error->errorCode->value, $error->getMessage(), $error->details, ErrorStatus::for($error->errorCode));
    }

    public static function failure(ErrorCode $code, string $message): JsonResponse
    {
        return self::error($code->value, $message, [], ErrorStatus::for($code));
    }

    /**
     * Presenta un `Result`: si es Ok, `$present(valor)` va en `data`; si es Err, el error de negocio con su estado HTTP.
     *
     * @param  Result<mixed>  $result
     * @param  (callable(mixed): mixed)|null  $present  Convierte el valor a datos JSON (por defecto, tal cual).
     */
    public static function result(Result $result, ?callable $present = null, int $okStatus = 200): JsonResponse
    {
        if ($result->isErr()) {
            return self::domainError($result->error());
        }

        $value = $result->value();

        return self::data($present === null ? $value : $present($value), $okStatus);
    }
}
