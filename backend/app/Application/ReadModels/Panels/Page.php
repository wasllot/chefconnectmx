<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/**
 * Una página de resultados: las filas y cuántas cumplen los filtros en total.
 *
 * @template-covariant T
 */
final readonly class Page
{
    /**
     * @param  list<T>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
