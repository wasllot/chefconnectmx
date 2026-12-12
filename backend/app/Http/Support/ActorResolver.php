<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Application\Actor;
use App\Application\UserRole;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/** Convierte la persona autenticada por el token (Sanctum) en el `Actor` que usan los casos de uso. La identidad sale solo del token. */
final class ActorResolver
{
    /** @throws AuthenticationException si la petición no trae un token válido (las rutas protegidas ya lo exigen con `auth:sanctum`). */
    public static function from(Request $request): Actor
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return new Actor($user->id, UserRole::from($user->role));
    }

    /** Como `from`, pero devuelve null si no hay sesión (rutas públicas que cambian según quién pregunta). */
    public static function maybe(Request $request): ?Actor
    {
        $user = $request->user('sanctum');

        return $user instanceof User ? new Actor($user->id, UserRole::from($user->role)) : null;
    }
}
