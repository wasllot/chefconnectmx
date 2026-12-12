<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Application\Ports\AccessTokenIssuer;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Tokens de acceso de Sanctum (`personal_access_tokens`). En la base solo queda el SHA-256 del token; su vida la fija
 * `config('sanctum.expiration')` (7 días). `App\Models\User` existe solo para esto.
 */
final class SanctumAccessTokenIssuer implements AccessTokenIssuer
{
    /** Nombre con el que se registran los tokens de sesión del front. */
    public const TOKEN_NAME = 'session';

    public function issue(string $userId): string
    {
        return User::query()->findOrFail($userId)->createToken(self::TOKEN_NAME)->plainTextToken;
    }

    public function revoke(string $userId, string $token): void
    {
        $found = PersonalAccessToken::findToken($token);
        if ($found !== null && self::belongsTo($found, $userId)) {
            $found->delete();
        }
    }

    public function revokeAllExcept(string $userId, ?string $keep): void
    {
        $query = PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('tokenable_id', $userId);

        $kept = $keep === null ? null : PersonalAccessToken::findToken($keep);
        if ($kept !== null && self::belongsTo($kept, $userId)) {
            $query->whereKeyNot($kept->getKey());
        }

        $query->delete();
    }

    private static function belongsTo(PersonalAccessToken $token, string $userId): bool
    {
        return $token->tokenable_type === (new User)->getMorphClass() && (string) $token->tokenable_id === $userId;
    }
}
