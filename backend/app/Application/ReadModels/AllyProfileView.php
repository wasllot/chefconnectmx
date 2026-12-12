<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyType;
use App\Domain\Pricing\PriceRange;
use App\Domain\Shared\LocalizedText;

/**
 * Perfil público del aliado (RF-03): la tarjeta del catálogo más biografía, galería, paquetes, reseñas y qué se verificó
 * (P-02). El perfil no lleva total estimado (`guestEstimate` siempre `null`): ahí lo calcula el selector de invitados.
 */
final readonly class AllyProfileView extends AllyListItem
{
    /**
     * @param  list<ZoneSummary>  $zones
     * @param  list<CuisineSummary>  $cuisines
     * @param  list<string>  $languages
     * @param  list<string>  $galleryPaths  Rutas relativas dentro del bucket público `ally-media`.
     * @param  list<PackageView>  $packages
     * @param  list<ReviewView>  $reviews
     */
    public function __construct(
        string $id,
        string $slug,
        AllyType $type,
        string $displayName,
        LocalizedText $headline,
        ?string $avatarPath,
        array $zones,
        array $cuisines,
        ?RatingSummary $rating,
        ?PriceRange $priceRange,
        public LocalizedText $bio,
        public int $experienceYears,
        public array $languages,
        public array $galleryPaths,
        public array $packages,
        public array $reviews,
        public ProfileVerification $verification = new ProfileVerification,
    ) {
        parent::__construct($id, $slug, $type, $displayName, $headline, $avatarPath, $zones, $cuisines, $rating, $priceRange);
    }
}
