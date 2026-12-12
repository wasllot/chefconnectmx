<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/** Un enlace del contenido (propiedad `href`/`url`/`link` o `<a href>` de un texto enriquecido). */
final readonly class ContentLink
{
    public function __construct(
        public string $href,
        public string $anchorText = '',
        public string $rel = '',
    ) {}

    public function isNofollow(): bool
    {
        return in_array('nofollow', preg_split('/\s+/', strtolower($this->rel)) ?: [], true);
    }
}
