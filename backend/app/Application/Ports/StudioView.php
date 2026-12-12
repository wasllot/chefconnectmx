<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceGuideline;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use DateTimeImmutable;

/** Todo lo que el aliado edita en su panel. */
final readonly class StudioView
{
    /**
     * @param  list<string>  $languages
     * @param  list<string>  $galleryPaths  Rutas relativas dentro del bucket público `ally-media`.
     * @param  ?string  $clabe  CLABE completa en claro (el repositorio la descifra); la pantalla solo muestra los últimos dígitos.
     * @param  list<string>  $zoneIds
     * @param  list<string>  $cuisineIds
     * @param  list<StudioDish>  $dishes
     * @param  list<StudioPackage>  $packages
     * @param  list<WeeklyWindow>  $windows
     * @param  list<string>  $blockedDates  Fechas locales bloqueadas (YYYY-MM-DD).
     * @param  list<PriceGuideline>  $guidelines  Rangos sugeridos por ChefConnectMX para este tipo de aliado (solo referencia).
     */
    public function __construct(
        public string $allyId,
        public string $userId,
        public AllyType $type,
        public string $slug,
        public string $displayName,
        public AllyStatus $status,
        public ?DateTimeImmutable $publishedAt,
        public ?string $reviewNote,
        public Locale $sourceLocale,
        public LocalizedText $headline,
        public LocalizedText $bio,
        public int $experienceYears,
        public array $languages,
        public ?string $transport,
        public ?string $certifications,
        public ?string $specialConditions,
        public int $maxEventsPerWeek,
        public ?string $avatarPath,
        public array $galleryPaths,
        public ?string $clabe,
        public array $zoneIds,
        public array $cuisineIds,
        public array $dishes,
        public array $packages,
        public array $windows,
        public array $blockedDates,
        public array $guidelines,
    ) {}
}
