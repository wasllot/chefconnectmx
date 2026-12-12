<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Shared\LocalizedText;

/** Estilo de cocina. */
final readonly class CuisineSummary
{
    public function __construct(
        public string $id,
        public string $slug,
        public LocalizedText $name,
    ) {}
}
