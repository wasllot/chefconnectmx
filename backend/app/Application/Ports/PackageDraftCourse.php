<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Catalog\CourseMode;
use App\Domain\Shared\LocalizedText;

/** Un tiempo dentro de un `PackageDraft`. */
final readonly class PackageDraftCourse
{
    /**
     * @param  list<string>  $dishIds
     */
    public function __construct(
        public string $id,
        public LocalizedText $name,
        public CourseMode $mode,
        public ?int $chooseCount,
        public array $dishIds,
    ) {}
}
