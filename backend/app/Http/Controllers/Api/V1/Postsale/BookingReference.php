<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Postsale;

use App\Application\ReadModels\BookingQueries;
use Illuminate\Support\Str;

/**
 * `{folio}` de las rutas `/bookings/{folio}/…` (acuerdo 1): el folio de la reserva o, si tiene forma de UUID, su id. El cuerpo nunca
 * trae `bookingId`: sale de la reserva resuelta.
 */
final class BookingReference
{
    /** Id de la reserva, o `null` si no existe. */
    public static function resolve(BookingQueries $queries, string $folioOrId): ?string
    {
        $view = Str::isUuid($folioOrId) ? $queries->getViewById($folioOrId) : $queries->getViewByFolio($folioOrId);

        return $view?->booking->id();
    }
}
