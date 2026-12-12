<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

/**
 * Captura de una CLABE. Viaja en claro solo hasta el repositorio, que guarda su huella y sus 4 últimos dígitos (nunca la CLABE).
 */
final readonly class NewClabeChange
{
    public function __construct(
        public string $id,
        public string $allyId,
        public string $clabe,
        /** 4 últimos dígitos de la CLABE anterior; `null` si es la primera. */
        public ?string $previousLast4,
        public bool $isChange,
        public string $changedBy,
    ) {}
}
