<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Err;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Errores del CMS con los códigos del catálogo cerrado (`ErrorCode`, que debe coincidir con el del front) y un `details.reason`
 * propio del CMS para que el panel muestre el mensaje exacto:
 *
 *  - Datos inválidos → `validation_failed` con `details.fields` (como el resto de la API) y `reason` (`reserved_path`, `path_taken`,
 *    `invalid_content`, `redirect_loop`…).
 *  - Conflicto con el estado actual (algo en uso, página de sistema) → `invalid_transition` con un `reason` de `CONFLICT_REASONS`;
 *    la capa HTTP lo responde con 409.
 */
final class CmsError
{
    /** Motivos de conflicto con el estado actual: la API los responde con HTTP 409. */
    public const CONFLICT_REASONS = ['media_in_use', 'block_in_use', 'system_page', 'folder_not_empty', 'builtin_template'];

    /** @param  array<string, mixed>  $extra */
    public static function invalid(string $field, string $message, string $reason, array $extra = []): Err
    {
        return Result::fail(ErrorCode::ValidationFailed, $message, ['fields' => [$field => [$message]], 'reason' => $reason] + $extra);
    }

    /** @param  array<string, mixed>  $extra */
    public static function conflict(string $reason, string $message, array $extra = []): Err
    {
        return Result::fail(ErrorCode::InvalidTransition, $message, ['reason' => $reason] + $extra);
    }

    public static function notFound(string $message = 'No se encontró lo que buscas'): Err
    {
        return Result::fail(ErrorCode::NotFound, $message);
    }

    public static function forbidden(string $message = 'No tienes permiso para hacer esto'): Err
    {
        return Result::fail(ErrorCode::Forbidden, $message);
    }
}
