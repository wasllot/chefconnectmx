<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/**
 * Filtros de `GET /admin/media`. `folderId = 'root'` = sin carpeta. `type` = `image` o `pdf`. Orden: `createdAt`, `name`,
 * `size` (con `-` = descendente; por defecto `-createdAt`).
 */
final readonly class MediaListFilter
{
    public function __construct(
        public ?string $q = null,
        public ?string $folderId = null,
        public ?string $type = null,
        public string $sort = '-createdAt',
        public int $page = 1,
        public int $perPage = 40,
    ) {}
}
