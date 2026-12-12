<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use Illuminate\Container\Attributes\Config;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;

/**
 * Herramienta de desarrollo: simula que el servidor de correo está caído para ver un correo fallar, reintentarse y reenviarse
 * desde «Correos». Solo existe con `APP_ENV=local` + `DEV_TOOLS=true` + pasarela simulada (como las rutas `/dev/*`); en cualquier
 * otro entorno `active()` es siempre `false`. El interruptor vive en la caché (compartida con el trabajador de la cola).
 */
final readonly class DevMailOutage
{
    private const KEY = 'chefconnect:dev-mail-outage';

    public function __construct(
        private Cache $cache,
        private Application $app,
        #[Config('chefconnect.dev_tools')]
        private mixed $devTools = false,
        #[Config('chefconnect.payments.driver')]
        private mixed $paymentsDriver = null,
    ) {}

    public function available(): bool
    {
        return $this->app->environment('local') && $this->devTools === true && $this->paymentsDriver === 'simulated';
    }

    public function active(): bool
    {
        return $this->available() && $this->cache->get(self::KEY) === true;
    }

    public function set(bool $down): void
    {
        if ($down) {
            $this->cache->forever(self::KEY, true);
        } else {
            $this->cache->forget(self::KEY);
        }
    }
}
