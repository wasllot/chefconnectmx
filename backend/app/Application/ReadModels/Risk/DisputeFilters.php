<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

use App\Domain\Risk\DisputeStatus;

/** Filtros de la tabla de contracargos. */
final readonly class DisputeFilters
{
    /**
     * @param  list<DisputeStatus>  $statuses  Vacío = todos.
     * @param  ?string  $due  `overdue` (plazo vencido y en curso) o `soon` (vence en las próximas 72 h y en curso).
     */
    public function __construct(
        public array $statuses = [],
        public ?string $due = null,
    ) {}
}
