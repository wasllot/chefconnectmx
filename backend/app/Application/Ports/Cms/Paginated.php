<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/**
 * Una página de resultados de un listado del panel: `{ items, total }` (total = coincidencias sin paginar).
 *
 * @template T
 */
final readonly class Paginated
{
    /** @param  list<T>  $items */
    public function __construct(
        public array $items,
        public int $total,
    ) {}
}
