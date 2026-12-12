<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\Redirects\RedirectOrigin;

/** Filtros de `GET /admin/redirects`: texto en origen o destino, origen de la regla y si está activa. */
final readonly class RedirectListFilter
{
    public function __construct(
        public ?string $q = null,
        public ?RedirectOrigin $origin = null,
        public ?bool $active = null,
        public int $page = 1,
        public int $perPage = 50,
    ) {}
}
