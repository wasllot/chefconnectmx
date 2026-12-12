<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\IndexedSeoEntity;

/** Una entidad del índice SEO con, por idioma, si va al sitemap (indexable y sin `sitemapInclude: false`). */
final readonly class SeoIndexEntry
{
    /** @param  array<string, bool>  $sitemap  Idioma (`es`) → ¿va al sitemap? */
    public function __construct(
        public IndexedSeoEntity $entity,
        public array $sitemap,
    ) {}
}
