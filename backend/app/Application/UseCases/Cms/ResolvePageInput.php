<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Domain\Shared\Locale;

/** `GET /cms/pages/resolve?locale=es&path=/nosotros` (ruta sin prefijo de idioma; `/` = portada). */
final readonly class ResolvePageInput
{
    public function __construct(
        public Locale $locale,
        public string $path,
    ) {}
}
