<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Ally\DishCategory;
use App\Domain\Shared\LocalizedText;

/** Platillo (o bebida) del aliado tal como lo edita en su panel. */
final readonly class StudioDish
{
    public function __construct(
        public string $id,
        public DishCategory $category,
        public LocalizedText $name,
        public LocalizedText $description,
        public ?string $photoPath,
    ) {}
}
