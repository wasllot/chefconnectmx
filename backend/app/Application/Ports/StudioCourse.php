<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Catalog\CourseMode;
use App\Domain\Shared\LocalizedText;

/** Un tiempo de un paquete en el panel del aliado. */
final readonly class StudioCourse
{
    /**
     * @param  list<string>  $dishIds  Ids de los platillos de este tiempo.
     */
    public function __construct(
        public int $position,
        public LocalizedText $name,
        public CourseMode $mode,
        public ?int $chooseCount,
        public array $dishIds,
    ) {}
}
