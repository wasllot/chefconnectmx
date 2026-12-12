<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Catalog\CourseMode;
use App\Domain\Shared\LocalizedText;

/** Un tiempo del paquete con sus platillos. */
final readonly class CourseView
{
    /**
     * @param  list<DishView>  $dishes
     */
    public function __construct(
        public string $id,
        public int $position,
        public LocalizedText $name,
        public CourseMode $mode,
        public ?int $chooseCount,
        public array $dishes,
    ) {}
}
