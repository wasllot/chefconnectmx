<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

/** Un salto de una cadena de redirecciones. `to` vacío con 410/451 = el recurso ya no existe (no se redirige). */
final readonly class RedirectHop
{
    public function __construct(
        public string $from,
        public string $to,
        public int $status,
        public ?string $ruleId = null,
    ) {}
}
