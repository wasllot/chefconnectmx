<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

/** Filtros de la tabla de correos. */
final readonly class EmailFilters
{
    /**
     * @param  list<EmailDeliveryStatus>  $statuses  Vacío = todos.
     */
    public function __construct(
        public array $statuses = [],
        public ?string $kind = null,
    ) {}
}
