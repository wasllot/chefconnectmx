<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Application\UserRole;
use App\Domain\Ally\AllyType;

/**
 * Filtros de las tablas del administrador. Cada tabla usa los suyos (ver docs/API-PANELS.md) e ignora el resto; todos son
 * opcionales (`null` o lista vacía = sin filtro).
 */
final readonly class TableFilters
{
    /**
     * @param  list<string>  $statuses  Estados (de reserva, aliado, reembolso o reclamación, según la tabla), ya validados.
     * @param  list<UserRole>  $roles
     */
    public function __construct(
        public array $statuses = [],
        public ?AllyType $allyType = null,
        /** Slug de la zona. */
        public ?string $zone = null,
        public ?string $allyId = null,
        public ?string $dinerId = null,
        public ?DateRange $range = null,
        /** Columna de fecha del filtro de reservas: `startsAt` (por omisión) o `createdAt`. */
        public string $dateField = 'startsAt',
        public ?bool $published = null,
        public array $roles = [],
        /** Tipo de reclamación (`noncompliance`, `health`, `damage`). */
        public ?string $claimType = null,
        public ?bool $visible = null,
        public ?int $rating = null,
        /** Acción exacta o prefijo terminado en punto (`booking.`). */
        public ?string $action = null,
        public ?string $entity = null,
        public ?string $actorId = null,
    ) {}
}
