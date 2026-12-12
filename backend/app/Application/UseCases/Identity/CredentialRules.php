<?php

declare(strict_types=1);

namespace App\Application\UseCases\Identity;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Reglas comunes de las credenciales: forma del correo guardado y contraseña mínima. */
final class CredentialRules
{
    /** Longitud mínima de una contraseña (la misma que exigía Supabase Auth y la identidad local del TS). */
    public const MIN_PASSWORD_LENGTH = 8;

    /** El correo se guarda y se busca recortado y en minúsculas. */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(Text::trim($email));
    }

    /** @return Result<null> */
    public static function checkPassword(string $password): Result
    {
        return mb_strlen($password) < self::MIN_PASSWORD_LENGTH
            ? Result::fail(ErrorCode::WeakPassword, 'La contraseña debe tener al menos '.self::MIN_PASSWORD_LENGTH.' caracteres')
            : Result::ok(null);
    }
}
