<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Pricing\PriceTier;
use App\Domain\Shared\LocalizedText;

/** Paquete de menú de un aliado: tiempos, rango de comensales y escalones de precio (RF-04, RF-05). */
final readonly class MenuPackage
{
    /**
     * @param  list<Course>  $courses
     * @param  list<PriceTier>  $tiers
     */
    public function __construct(
        public string $id,
        public string $allyId,
        public LocalizedText $name,
        public LocalizedText $description,
        public int $durationMinutes,
        public int $minGuests,
        public int $maxGuests,
        public array $courses,
        public array $tiers,
        public bool $active,
    ) {}
}
