<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageTemplate;
use App\Domain\Shared\Locale;

/**
 * Filtros de `GET /admin/cms/pages`. Sin `status`, las archivadas no aparecen. Orden: `updatedAt`, `title`, `path`,
 * `publishedAt` (con `-` delante = descendente; por defecto `-updatedAt`).
 */
final readonly class PageListFilter
{
    public function __construct(
        public ?string $q = null,
        public ?PageStatus $status = null,
        public ?Locale $locale = null,
        public ?PageTemplate $template = null,
        public string $sort = '-updatedAt',
        public int $page = 1,
        public int $perPage = 20,
    ) {}
}
