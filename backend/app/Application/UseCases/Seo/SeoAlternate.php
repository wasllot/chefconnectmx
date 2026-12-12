<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Shared\Locale;

/** Versión de la misma página en un idioma (hreflang): ruta sin prefijo y URL absoluta con prefijo. */
final readonly class SeoAlternate
{
    public function __construct(
        public Locale $locale,
        public string $path,
        public string $url,
    ) {}
}
