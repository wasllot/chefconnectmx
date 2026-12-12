<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\BookingView;
use App\Domain\Shared\ErrorCode;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Resuelve el `{folio}` de las rutas de reservas (acuerdo 1 de docs/API.md): es el folio (`CCMX-…`) o, si tiene forma de UUID,
 * el id de la reserva. El cuerpo de las peticiones nunca trae `bookingId`: sale de la reserva resuelta.
 */
final readonly class BookingLocator
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    public function __construct(private BookingQueries $queries) {}

    public function find(string $reference): ?BookingView
    {
        return preg_match(self::UUID, $reference) === 1
            ? $this->queries->getViewById(strtolower($reference))
            : $this->queries->getViewByFolio($reference);
    }

    /** `404 not_found` para una reserva que no existe (o que quien pregunta no puede ver). */
    public static function notFound(): JsonResponse
    {
        return ApiResponse::failure(ErrorCode::NotFound, 'La reserva no existe');
    }
}
