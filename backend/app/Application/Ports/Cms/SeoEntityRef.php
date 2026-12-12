<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\SeoEntityType;

/** Referencia legible a una entidad con SEO (para "frase clave ya usada" y la auditoría). */
final readonly class SeoEntityRef
{
    public function __construct(
        public SeoEntityType $entityType,
        public string $entityId,
        public string $label,
    ) {}
}
