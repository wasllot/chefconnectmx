<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Tokens de acceso de la API (la sesión del front). El token en claro solo se conoce al emitirlo. */
interface AccessTokenIssuer
{
    /** Emite un token nuevo para la persona y lo devuelve en claro (es lo que el front guarda en su cookie). */
    public function issue(string $userId): string;

    /** Revoca ese token si es de esa persona; si no existe o es de otra, no hace nada. */
    public function revoke(string $userId, string $token): void;

    /** Revoca todos los tokens de la persona salvo `$keep` (p. ej. tras cambiar la contraseña). */
    public function revokeAllExcept(string $userId, ?string $keep): void;
}
