<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Una página publicada e indexable para el sitemap, con sus traducciones publicadas (`path` sin prefijo de idioma). */
final readonly class SitemapEntry
{
    /** @param  list<PageTranslationRef>  $alternates  Traducciones publicadas, incluida la propia. */
    public function __construct(
        public string $pageId,
        public Locale $locale,
        public string $path,
        public DateTimeImmutable $updatedAt,
        public array $alternates,
    ) {}
}
