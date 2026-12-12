<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Application\Ports\PasswordHasher;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Hashing\Hasher;
use RuntimeException;

/**
 * Contraseñas con el `Hash` de Laravel (bcrypt con sal; el costo lo da `BCRYPT_ROUNDS`).
 *
 * Para que una cuenta inexistente tarde lo mismo que una contraseña equivocada se verifica contra un hash ficticio del mismo
 * algoritmo y costo. Se guarda en la caché (calcularlo cuesta lo mismo que verificar) y se rehace si cambia la configuración.
 */
final readonly class LaravelPasswordHasher implements PasswordHasher
{
    private const DUMMY_CACHE_KEY = 'chefconnect:auth:dummy-password-hash';

    public function __construct(
        private Hasher $hasher,
        private Cache $cache,
    ) {}

    public function hash(string $password): string
    {
        return $this->hasher->make($password);
    }

    public function verify(string $password, ?string $hash): bool
    {
        if ($hash === null || ! self::looksLikeHash($hash)) {
            $this->check($password, $this->dummyHash());

            return false;
        }

        return $this->check($password, $hash);
    }

    private function check(string $password, string $hash): bool
    {
        try {
            return $this->hasher->check($password, $hash);
        } catch (RuntimeException) {
            // Hash de otro algoritmo (Laravel se niega a compararlo): no coincide.
            return false;
        }
    }

    /** ¿Es un hash que PHP reconoce? (las cuentas de prueba sin contraseña guardan un marcador como '!'). */
    private static function looksLikeHash(string $value): bool
    {
        return password_get_info($value)['algo'] !== null;
    }

    private function dummyHash(): string
    {
        $cached = $this->cache->get(self::DUMMY_CACHE_KEY);
        if (is_string($cached) && self::looksLikeHash($cached) && ! $this->hasher->needsRehash($cached)) {
            return $cached;
        }

        $dummy = $this->hasher->make(bin2hex(random_bytes(16)));
        $this->cache->forever(self::DUMMY_CACHE_KEY, $dummy);

        return $dummy;
    }
}
