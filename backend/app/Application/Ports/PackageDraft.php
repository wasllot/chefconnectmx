<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\LocalizedText;

/** Paquete completo a guardar (tiempos, platillos y escalones). */
final readonly class PackageDraft
{
    /**
     * @param  ?string  $existingId  Id del paquete a reemplazar, o `null` si es nuevo.
     * @param  string  $id  Id que tendrá el paquete (el existente, o uno nuevo).
     * @param  string  $replacementId  Id del paquete nuevo si el existente ya tiene reservas y debe conservarse intacto (se archiva y se reemplaza).
     * @param  ?string  $photoPath  `null` = no cambiar la foto (en el TS era `undefined`).
     * @param  list<PackageDraftCourse>  $courses
     * @param  list<StudioTier>  $tiers
     * @param  PackageInclusions  $inclusions  «Qué incluye / qué no» (P-01); se guarda completo en cada versión.
     * @param  LocalizedText  $inclusionsNote  Nota libre sobre lo que incluye (vacía = sin nota).
     */
    public function __construct(
        public ?string $existingId,
        public string $id,
        public string $replacementId,
        public LocalizedText $name,
        public LocalizedText $description,
        public LocalizedText $pairing,
        public LocalizedText $includedEquipment,
        public int $durationMinutes,
        public int $minGuests,
        public int $maxGuests,
        public array $courses,
        public array $tiers,
        public ?string $photoPath = null,
        public PackageInclusions $inclusions = new PackageInclusions,
        public LocalizedText $inclusionsNote = new LocalizedText('', ''),
    ) {}
}
