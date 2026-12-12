<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Shared\Locale;

/** `GET /admin/seo/links/suggest?q=&locale=`. */
final readonly class SuggestLinksInput
{
    public function __construct(
        public string $q,
        public Locale $locale,
        public int $limit = 15,
    ) {}
}
