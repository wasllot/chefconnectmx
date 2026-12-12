<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\LocalizedText;

/** Un paquete de menú en el panel del aliado. */
final readonly class StudioPackage
{
    /**
     * @param  bool  $hasBookings  Ya tiene reservas: al editarlo se crea una versión nueva y la anterior se conserva.
     * @param  list<StudioCourse>  $courses
     * @param  list<StudioTier>  $tiers
     * @param  PackageInclusions  $inclusions  «Qué incluye / qué no» (P-01).
     * @param  LocalizedText  $inclusionsNote  Nota libre sobre lo que incluye (vacía = sin nota).
     */
    public function __construct(
        public string $id,
        public int $position,
        public LocalizedText $name,
        public LocalizedText $description,
        public LocalizedText $pairing,
        public LocalizedText $includedEquipment,
        public int $durationMinutes,
        public int $minGuests,
        public int $maxGuests,
        public ?string $photoPath,
        public bool $hasBookings,
        public array $courses,
        public array $tiers,
        public PackageInclusions $inclusions = new PackageInclusions,
        public LocalizedText $inclusionsNote = new LocalizedText('', ''),
    ) {}
}
