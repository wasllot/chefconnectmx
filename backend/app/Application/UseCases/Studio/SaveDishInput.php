<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;
use App\Domain\Ally\DishCategory;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;

final readonly class SaveDishInput
{
    /**
     * @param  ?string  $dishId  Platillo a editar, o `null` para crear uno nuevo.
     */
    public function __construct(
        public Actor $actor,
        public Locale $sourceLocale,
        public ?string $dishId,
        public DishCategory $category,
        public LocalizedText $name,
        public LocalizedText $description,
        public bool $retranslate = false,
    ) {}
}
