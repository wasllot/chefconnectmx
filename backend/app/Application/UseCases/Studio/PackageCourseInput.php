<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Domain\Catalog\CourseMode;
use App\Domain\Shared\LocalizedText;

/** Un tiempo del paquete tal como lo captura el aliado (elemento de `SavePackageInput::$courses`). */
final readonly class PackageCourseInput
{
    /**
     * @param  ?int  $chooseCount  Solo cuenta en `ChooseN` ("elige N de M").
     * @param  list<string>  $dishIds
     */
    public function __construct(
        public LocalizedText $name,
        public CourseMode $mode,
        public ?int $chooseCount,
        public array $dishIds,
    ) {}
}
