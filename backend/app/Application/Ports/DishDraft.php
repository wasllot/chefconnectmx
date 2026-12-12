<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Ally\DishCategory;
use App\Domain\Shared\LocalizedText;

/** Platillo a crear o actualizar. */
final readonly class DishDraft
{
    /**
     * @param  ?string  $id  Id del platillo a actualizar, o `null` si es nuevo.
     * @param  ?string  $photoPath  `null` = no cambiar la foto (en el TS era `undefined`; los casos de uso nunca la borran).
     */
    public function __construct(
        public ?string $id,
        public DishCategory $category,
        public LocalizedText $name,
        public LocalizedText $description,
        public ?string $photoPath = null,
    ) {}
}
