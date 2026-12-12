<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings\Support;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\BookingView;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Domain\Shared\MexicoTime;

/** Aliados para recomendar si una solicitud se rechaza o vence (RF-09; `findAlternatives` de `use-cases/shared.ts`). */
final class Alternatives
{
    private const LIMIT = 3;

    /**
     * Aliados del mismo tipo, zona y fecha (local) que admiten ese número de invitados, sin el aliado de la reserva.
     *
     * @return list<AllyListItem>
     */
    public static function find(CatalogReader $catalog, BookingView $view): array
    {
        $props = $view->booking->props;

        return $catalog->search(new CatalogFilters(
            type: $view->ally->type,
            zoneSlug: $view->zone->slug,
            date: MexicoTime::toLocalDateTime($props->startsAt)->date,
            guests: $props->guests,
            excludeAllyId: $props->allyId,
            limit: self::LIMIT,
        ));
    }
}
