<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;
use App\Application\Ports\StudioTier;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;

final readonly class SavePackageInput
{
    /**
     * @param  ?string  $packageId  Paquete activo a editar, o `null` para crear uno nuevo.
     * @param  list<PackageCourseInput>  $courses
     * @param  list<StudioTier>  $tiers  Escalones de precio fijo por persona (centavos enteros).
     * @param  ?PackageInclusions  $inclusions  «Qué incluye / qué no» (P-01). `null` = conservar lo del paquete que se edita
     *                                          (o el reparto estándar del tipo de aliado si es nuevo).
     * @param  ?LocalizedText  $inclusionsNote  Nota libre sobre lo que incluye. `null` = conservar la actual.
     */
    public function __construct(
        public Actor $actor,
        public Locale $sourceLocale,
        public ?string $packageId,
        public LocalizedText $name,
        public LocalizedText $description,
        public LocalizedText $pairing,
        public LocalizedText $includedEquipment,
        public int $durationMinutes,
        public int $minGuests,
        public int $maxGuests,
        public array $courses,
        public array $tiers,
        public bool $retranslate = false,
        public ?PackageInclusions $inclusions = null,
        public ?LocalizedText $inclusionsNote = null,
    ) {}
}
