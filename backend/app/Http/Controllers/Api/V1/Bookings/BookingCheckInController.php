<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\UseCases\Bookings\CheckInBooking;
use App\Application\UseCases\Bookings\CheckInBookingInput;
use App\Application\UseCases\Bookings\CheckInBookingOutput;
use App\Http\Controllers\Controller;
use App\Http\Presenters\OperationsPresenter;
use App\Http\Requests\Bookings\CheckInRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/**
 * `POST /bookings/{folio}/check-in` (A-04): el aliado de la reserva marca «Confirmar asistencia», «Voy en camino», «Inicié» o
 * «Terminé». El caso de uso decide permiso (`403`), estado (`invalid_transition`), orden (`check_in_out_of_order`) y ventana
 * (`check_in_window_closed`).
 */
final class BookingCheckInController extends Controller
{
    public function __invoke(string $folio, CheckInRequest $request, BookingLocator $locator, CheckInBooking $checkIn): JsonResponse
    {
        $view = $locator->find($folio);
        if ($view === null) {
            return BookingLocator::notFound();
        }

        return ApiResponse::result(
            $checkIn->execute(new CheckInBookingInput(
                bookingId: $view->booking->id(),
                actor: ActorResolver::from($request),
                step: $request->step(),
            )),
            static fn (CheckInBookingOutput $output): array => OperationsPresenter::checkIn($output),
        );
    }
}
