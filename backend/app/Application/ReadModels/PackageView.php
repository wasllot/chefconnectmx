<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Catalog\PackageInclusions;
use App\Domain\Pricing\PriceTier;
use App\Domain\Shared\LocalizedText;

/** Paquete de menú tal como se muestra en el perfil público. */
final readonly class PackageView
{
    /**
     * @param  list<CourseView>  $courses
     * @param  list<PriceTier>  $tiers
     * @param  PackageInclusions  $inclusions  «Qué incluye / qué no» (P-01).
     * @param  ?LocalizedText  $inclusionsNote  Nota libre del aliado sobre lo que incluye; `null` si no escribió nada.
     */
    public function __construct(
        public string $id,
        public LocalizedText $name,
        public LocalizedText $description,
        public ?LocalizedText $pairing,
        public ?LocalizedText $includedEquipment,
        public int $durationMinutes,
        public int $minGuests,
        public int $maxGuests,
        public ?string $photoPath,
        public array $courses,
        public array $tiers,
        public PackageInclusions $inclusions = new PackageInclusions,
        public ?LocalizedText $inclusionsNote = null,
    ) {}
}
