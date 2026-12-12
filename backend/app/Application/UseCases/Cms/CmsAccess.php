<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;
use App\Application\UserRole;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Quién administra el contenido: el rol `editor` (contenido, medios y SEO) y el administrador. */
final class CmsAccess
{
    public static function canEdit(Actor $actor): bool
    {
        return $actor->role === UserRole::Editor || $actor->role === UserRole::Admin;
    }

    /** @return Result<null> */
    public static function requireEditor(Actor $actor): Result
    {
        return self::canEdit($actor)
            ? Result::ok(null)
            : CmsError::forbidden('Solo el equipo de contenido puede hacer esto');
    }

    /** @return Result<null> */
    public static function requireAdmin(Actor $actor): Result
    {
        return $actor->isAdmin()
            ? Result::ok(null)
            : CmsError::forbidden('Solo el administrador puede cambiar esto');
    }
}
