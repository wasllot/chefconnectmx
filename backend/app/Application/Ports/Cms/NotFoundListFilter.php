<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\NotFound\NotFoundStatus;

/** Filtros de `GET /admin/seo/not-found`. Orden: `hits`, `lastSeenAt`, `path` (con `-` = descendente; por defecto `-hits`). */
final readonly class NotFoundListFilter
{
    public function __construct(
        public ?NotFoundStatus $status = null,
        public ?string $q = null,
        public string $sort = '-hits',
        public int $page = 1,
        public int $perPage = 50,
    ) {}
}
