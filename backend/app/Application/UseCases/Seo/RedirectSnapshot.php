<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\Redirects\RedirectRule;

/** Instantánea de redirecciones activas para el `proxy.ts` del front; `version` cambia cuando cambia cualquier regla. */
final readonly class RedirectSnapshot
{
    /** @param  list<RedirectRule>  $rules  En el orden del motor: exactas, prefijos (más largo primero) y expresiones. */
    public function __construct(
        public string $version,
        public array $rules,
    ) {}
}
