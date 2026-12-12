<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\DishCategory;
use App\Domain\Shared\LocalizedText;

/** Platillo (o bebida) tal como se muestra en el perfil público. */
final readonly class DishView
{
    public function __construct(
        public string $id,
        public DishCategory $category,
        public LocalizedText $name,
        public LocalizedText $description,
        public ?string $photoPath,
    ) {}
}
