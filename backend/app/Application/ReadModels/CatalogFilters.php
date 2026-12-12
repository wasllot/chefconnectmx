<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyType;
use App\Domain\Shared\Money;

/** Filtros de la búsqueda del catálogo. Todos opcionales: `null` = sin filtro. */
final readonly class CatalogFilters
{
    /**
     * @param  ?int  $guests  Solo aliados con un paquete activo que admita este número de invitados.
     * @param  ?string  $date  Fecha local (YYYY-MM-DD): excluye a quien no trabaja ese día o la bloqueó.
     */
    public function __construct(
        public ?AllyType $type = null,
        public ?string $zoneSlug = null,
        public ?string $cuisineSlug = null,
        public ?int $guests = null,
        public ?string $date = null,
        public ?Money $minPricePerPerson = null,
        public ?Money $maxPricePerPerson = null,
        public ?string $excludeAllyId = null,
        public ?int $limit = null,
        public ?int $offset = null,
    ) {}
}
