<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Shared\LocalizedText;

/** Un tiempo del paquete (entrada, plato fuerte, postre…). */
final readonly class Course
{
    /**
     * @param  ?int  $chooseCount  Solo aplica a `ChooseN`.
     * @param  list<string>  $options  Ids de los platillos (o bebidas) que se pueden servir / elegir en este tiempo.
     */
    public function __construct(
        public string $id,
        public int $position,
        public LocalizedText $name,
        public CourseMode $mode,
        public ?int $chooseCount,
        public array $options,
    ) {}
}
