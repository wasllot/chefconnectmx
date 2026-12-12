<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\PageStatus;
use App\Domain\Shared\Locale;

/** Una página del mismo grupo de traducción (hreflang, alternativas y panel). `path` va sin prefijo de idioma. */
final readonly class PageTranslationRef
{
    public function __construct(
        public string $pageId,
        public Locale $locale,
        public string $path,
        public PageStatus $status,
        public string $title,
    ) {}
}
