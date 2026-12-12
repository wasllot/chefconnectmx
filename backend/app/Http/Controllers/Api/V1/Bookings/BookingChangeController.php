<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Application\UseCases\Bookings\CancelBookingOutput;
use App\Application\UseCases\Bookings\RescheduleBooking;
use App\Application\UseCases\Bookings\RescheduleBookingInput;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CancellationPresenter;
use App\Http\Requests\Bookings\CancelBookingRequest;
use App\Http\Requests\Bookings\RescheduleBookingRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/**
 * Cambios a una reserva ya hecha (RF-11): `POST /bookings/{folio}/cancel` y `/reschedule`. La autorización (comensal, aliado o
 * administrador; fuerza mayor solo el administrador; reprogramar solo el comensal) la decide cada caso de uso.
 */
final class BookingChangeController extends Controller
{
    /** Cuerpo `{ reason, onBehalfOf? }`. Responde `CancelBookingOutput`: `{ outcome: { kind, … }, status }`. */
    public function cancel(string $folio, CancelBookingRequest $request, BookingLocator $locator, CancelBooking $cancel): JsonResponse
    {
        $view = $locator->find($folio);
        if ($view === null) {
            return BookingLocator::notFound();
        }

        return ApiResponse::result(
            $cancel->execute(new CancelBookingInput(
                bookingId: $view->booking->id(),
                actor: ActorResolver::from($request),
                reason: $request->reason(),
                onBehalfOf: $request->onBehalfOf(),
            )),
            static fn (CancelBookingOutput $output): array => CancellationPresenter::cancelOutput($output),
        );
    }

    /** Cuerpo `{ newStartsAt }` (ISO). Responde `null`. */
    public function reschedule(string $folio, RescheduleBookingRequest $request, BookingLocator $locator, RescheduleBooking $reschedule): JsonResponse
    {
        $view = $locator->find($folio);
        if ($view === null) {
            return BookingLocator::notFound();
        }

        return ApiResponse::result($reschedule->execute(new RescheduleBookingInput(
            bookingId: $view->booking->id(),
            actor: ActorResolver::from($request),
            newStartsAt: $request->newStartsAt(),
        )));
    }
}
