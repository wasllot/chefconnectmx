<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;
use App\Domain\Catalog\WeeklyWindow;

final readonly class SaveAvailabilityInput
{
    /**
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates  Fechas locales (YYYY-MM-DD).
     */
    public function __construct(
        public Actor $actor,
        public array $windows,
        public array $blockedDates,
    ) {}
}
