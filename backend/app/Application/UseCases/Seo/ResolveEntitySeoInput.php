<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/**
 * `GET /seo/resolve?entityType=ally&slug=ana-lopez&locale=es` (también `zone`, `occasion` y `listing` con `slug=allies`).
 * `allyType` (opcional) acota la búsqueda del aliado.
 */
final readonly class ResolveEntitySeoInput
{
    public function __construct(
        public SeoEntityType $entityType,
        public string $slug,
        public Locale $locale,
        public ?string $allyType = null,
    ) {}
}
