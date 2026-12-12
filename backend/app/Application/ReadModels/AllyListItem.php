<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyType;
use App\Domain\Pricing\PriceRange;
use App\Domain\Shared\LocalizedText;

/**
 * Tarjeta del catálogo (RF-01). No es `final` porque `AllyProfileView` la extiende (en el JSON del API sus propiedades
 * van al mismo nivel, como en el TS).
 */
readonly class AllyListItem
{
    /**
     * @param  list<ZoneSummary>  $zones
     * @param  list<CuisineSummary>  $cuisines
     * @param  ?PriceRange  $priceRange  Rango "desde $X hasta $Y" por persona, de los paquetes activos.
     * @param  ?GuestEstimate  $guestEstimate  Total estimado para los invitados del filtro (P-01); `null` sin ese filtro.
     */
    public function __construct(
        public string $id,
        public string $slug,
        public AllyType $type,
        public string $displayName,
        public LocalizedText $headline,
        public ?string $avatarPath,
        public array $zones,
        public array $cuisines,
        public ?RatingSummary $rating,
        public ?PriceRange $priceRange,
        public ?GuestEstimate $guestEstimate = null,
    ) {}
}
