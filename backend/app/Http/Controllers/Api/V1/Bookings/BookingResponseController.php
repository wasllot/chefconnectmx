<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\UseCases\Bookings\AcceptBookingRequest;
use App\Application\UseCases\Bookings\AcceptBookingRequestInput;
use App\Application\UseCases\Bookings\RejectBookingRequest;
use App\Application\UseCases\Bookings\RejectBookingRequestInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\AcceptBookingBodyRequest;
use App\Http\Requests\Bookings\RejectBookingReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/**
 * Respuesta del aliado a una solicitud (RF-08, RF-09): `POST /bookings/{folio}/accept` y `/reject`. Quién puede responder
 * (el aliado de la reserva o un administrador) y en qué estado lo decide el caso de uso: `403 forbidden`, `409 slot_taken`,
 * `422 invalid_transition`/`response_deadline_passed`, `502 payment_gateway_failure`…
 */
final class BookingResponseController extends Controller
{
    /**
     * Cuerpo `{ allergiesConfirmed?: boolean }` (P-05: obligatorio en `true` si la solicitud trae alergias, si no
     * `422 allergies_not_confirmed`). Responde `null`; el comensal recibe el enlace de pago por correo.
     */
    public function accept(string $folio, AcceptBookingBodyRequest $request, BookingLocator $locator, AcceptBookingRequest $accept): JsonResponse
    {
        $view = $locator->find($folio);
        if ($view === null) {
            return BookingLocator::notFound();
        }

        return ApiResponse::result($accept->execute(new AcceptBookingRequestInput(
            bookingId: $view->booking->id(),
            actor: ActorResolver::from($request),
            allergiesConfirmed: $request->allergiesConfirmed(),
        )));
    }

    /** Cuerpo `{ reason: string | null }`. Responde `null`. */
    public function reject(string $folio, RejectBookingReasonRequest $request, BookingLocator $locator, RejectBookingRequest $reject): JsonResponse
    {
        $view = $locator->find($folio);
        if ($view === null) {
            return BookingLocator::notFound();
        }

        return ApiResponse::result($reject->execute(new RejectBookingRequestInput(
            bookingId: $view->booking->id(),
            actor: ActorResolver::from($request),
            reason: $request->reason(),
        )));
    }
}
