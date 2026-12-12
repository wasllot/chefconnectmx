<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyType;
use DateTimeImmutable;

/** Tipo, slug y última modificación de un aliado aprobado (sitemap y generación estática). */
final readonly class PublicSlug
{
    public function __construct(
        public AllyType $type,
        public string $slug,
        public DateTimeImmutable $updatedAt,
    ) {}
}
