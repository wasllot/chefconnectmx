<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

/** Zona de servicio (Bahía de Banderas, Puerto Vallarta…). El nombre ya viene en el idioma de la zona. */
final readonly class ZoneSummary
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
    ) {}
}
