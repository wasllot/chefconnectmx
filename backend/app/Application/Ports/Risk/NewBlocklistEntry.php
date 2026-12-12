<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

/** CLABE que entra a la lista de bloqueo. Viaja en claro solo hasta el repositorio, que guarda su huella. */
final readonly class NewBlocklistEntry
{
    public function __construct(
        public string $id,
        public string $clabe,
        public string $reason,
        public string $createdBy,
    ) {}
}
