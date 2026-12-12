<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Shared\Locale;

/** `POST /admin/redirects/test`: una ruta (con o sin prefijo de idioma) y, opcional, el idioma para agregarle el prefijo. */
final readonly class TestRedirectInput
{
    public function __construct(
        public string $path,
        public ?Locale $locale = null,
    ) {}
}
