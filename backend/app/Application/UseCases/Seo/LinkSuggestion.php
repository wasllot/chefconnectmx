<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

/** Sugerencia de enlace interno: título, ruta pública con prefijo de idioma y tipo (`page`, `ally`, `zone`, `occasion`, `listing`). */
final readonly class LinkSuggestion
{
    public function __construct(
        public string $title,
        public string $path,
        public string $type,
    ) {}
}
