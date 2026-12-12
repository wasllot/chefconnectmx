<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Shared\Locale;

/** Una página señalada por la auditoría SEO. `path` sin prefijo de idioma. */
final readonly class SeoAuditItem
{
    public function __construct(
        public string $entityType,
        public string $entityId,
        public Locale $locale,
        public string $label,
        public string $path,
    ) {}
}
