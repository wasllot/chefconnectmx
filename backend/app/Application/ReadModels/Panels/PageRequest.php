<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/** Página pedida de una tabla del panel: número (desde 1), tamaño, búsqueda libre y orden. */
final readonly class PageRequest
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /** Filas que entran en una exportación CSV. */
    public const EXPORT_ROWS = 10_000;

    public function __construct(
        public int $page = 1,
        public int $perPage = self::DEFAULT_PER_PAGE,
        /** Búsqueda libre ya recortada; `null` si no hay. */
        public ?string $q = null,
        /** Clave de orden de la tabla (`createdAt`, `name`…); `null` = la de omisión de la tabla. */
        public ?string $sort = null,
        /** `true` = descendente; `null` = la dirección de omisión de la tabla. */
        public ?bool $descending = null,
    ) {}

    /** Todas las filas de una exportación (la primera página de `EXPORT_ROWS`). */
    public function forExport(): self
    {
        return new self(1, self::EXPORT_ROWS, $this->q, $this->sort, $this->descending);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
