<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use DateTimeImmutable;

/** Enlaces de lo publicado (tabla `page_links`): páginas huérfanas y auditoría. */
interface PageLinkRepository
{
    /**
     * Reemplaza los enlaces que salen de una página (`page`, id de la página) o de un global (`global`, id `header:es`).
     *
     * @param  list<PageLinkRecord>  $links
     */
    public function replace(string $fromType, string $fromId, array $links, DateTimeImmutable $now): void;
}
