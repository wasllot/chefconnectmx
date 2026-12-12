<?php

declare(strict_types=1);

namespace App\Http\Presenters\Cms;

use App\Domain\Cms\CmsError;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Result;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ErrorStatus;
use Illuminate\Http\JsonResponse;

/**
 * Sobre JSON de las rutas del CMS: igual que `ApiResponse`, más una regla propia: los errores cuyo `details.reason` es un
 * conflicto con el estado actual (`media_in_use`, `block_in_use`, `system_page`, `folder_not_empty`, `builtin_template`) se
 * responden con 409 (el código sigue siendo uno del catálogo común: `invalid_transition`).
 */
final class CmsResponse
{
    /**
     * @param  Result<mixed>  $result
     * @param  (callable(mixed): mixed)|null  $present
     */
    public static function result(Result $result, ?callable $present = null, int $okStatus = 200): JsonResponse
    {
        if ($result->isErr()) {
            return self::error($result->error());
        }
        $value = $result->value();

        return ApiResponse::data($present === null ? $value : $present($value), $okStatus);
    }

    public static function error(DomainError $error): JsonResponse
    {
        $reason = $error->details['reason'] ?? null;
        $status = in_array($reason, CmsError::CONFLICT_REASONS, true) ? 409 : ErrorStatus::for($error->errorCode);

        return ApiResponse::error($error->errorCode->value, $error->getMessage(), $error->details, $status);
    }
}
