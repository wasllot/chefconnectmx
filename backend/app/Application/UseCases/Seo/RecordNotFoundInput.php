<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Shared\Locale;

/** `POST /cms/not-found` (servicio): la ruta que respondió 404 en el front, su idioma y el referente. */
final readonly class RecordNotFoundInput
{
    public function __construct(
        public string $path,
        public ?Locale $locale = null,
        public ?string $referrer = null,
    ) {}
}
