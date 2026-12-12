<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Application\UserRole;

/**
 * Quién ve una reclamación: el administrador todas; el comensal las que abrió; el aliado las de sus reservas. Para cualquier otra
 * persona la reclamación "no existe" (404, no 403).
 */
final class ClaimAccess
{
    public static function canSee(Actor $actor, string $dinerId, string $allyUserId): bool
    {
        return $actor->isAdmin() || $actor->userId === $dinerId || $actor->userId === $allyUserId;
    }

    /**
     * Alcance de una lista para esa persona: `[dinerId, allyUserId]` (ambos null = todas, solo el administrador); `null` si su rol
     * no tiene reclamaciones que ver (editor).
     *
     * @return array{?string, ?string}|null
     */
    public static function scope(Actor $actor): ?array
    {
        return match ($actor->role) {
            UserRole::Admin => [null, null],
            UserRole::Diner => [$actor->userId, null],
            UserRole::Ally => [null, $actor->userId],
            default => null,
        };
    }
}
