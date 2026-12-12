<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/** Un enlace guardado de una página o global publicado. `toPath` es la ruta interna sin prefijo de idioma (null si es externo). */
final readonly class PageLinkRecord
{
    public function __construct(
        public ?string $toPath,
        public string $toUrl,
        public string $anchorText,
        public string $rel,
        public bool $isInternal,
        /** Idioma del destino: el del prefijo `/es` o `/en` del enlace o, sin prefijo, el de quien enlaza. */
        public string $locale,
    ) {}
}
