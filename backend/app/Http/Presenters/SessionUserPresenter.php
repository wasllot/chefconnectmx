<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Ports\SessionUser;
use App\Application\UseCases\Identity\AuthSession;
use App\Application\UseCases\Identity\Registration;

/** JSON de la persona con sesión (`SessionUser`) y de las respuestas de las rutas de cuentas. */
final class SessionUserPresenter
{
    /**
     * @return array{id: string, role: string, fullName: string, email: string, phone: string, locale: string}
     */
    public static function user(SessionUser $user): array
    {
        return [
            'id' => $user->id,
            'role' => $user->role->value,
            'fullName' => $user->fullName,
            'email' => $user->email,
            'phone' => $user->phone,
            'locale' => $user->locale->value,
        ];
    }

    /**
     * `{ token, user }` de `POST /auth/login` y `POST /auth/email-link/redeem`.
     *
     * @return array{token: string, user: array<string, string>}
     */
    public static function session(AuthSession $session): array
    {
        return ['token' => $session->token, 'user' => self::user($session->user)];
    }

    /**
     * `{ needsEmailVerification, token, user }` de `POST /auth/register` (token y usuario en null si falta verificar el correo).
     *
     * @return array{needsEmailVerification: bool, token: ?string, user: array<string, string>|null}
     */
    public static function registration(Registration $registration): array
    {
        return [
            'needsEmailVerification' => $registration->needsEmailVerification,
            'token' => $registration->session?->token,
            'user' => $registration->session === null ? null : self::user($registration->session->user),
        ];
    }
}
