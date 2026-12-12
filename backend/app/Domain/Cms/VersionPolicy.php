<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Control de concurrencia optimista de los borradores: quien guarda dice sobre qué versión trabajó (`baseVersionNo`, 0 si la
 * página no tiene ninguna). Si otra persona guardó después, la versión más reciente ya no es esa → `concurrency_conflict`.
 */
final class VersionPolicy
{
    /** Autoguardados que se conservan por página (las versiones `draft` y `published` se conservan todas). */
    public const AUTOSAVE_KEEP = 50;

    /** @return Result<null> */
    public static function checkBase(int $baseVersionNo, int $latestVersionNo): Result
    {
        if ($baseVersionNo === $latestVersionNo) {
            return Result::ok(null);
        }

        return Result::fail(
            ErrorCode::ConcurrencyConflict,
            'Otra persona guardó esta página mientras la editabas; recarga para ver sus cambios',
            ['baseVersionNo' => $baseVersionNo, 'currentVersionNo' => $latestVersionNo],
        );
    }
}
