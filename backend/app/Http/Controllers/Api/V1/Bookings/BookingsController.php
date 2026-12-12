<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Bookings\SubmitBookingRequest;
use App\Application\UseCases\Bookings\SubmitBookingRequestOutput;
use App\Application\UseCases\Bookings\Support\BookingAccess;
use App\Application\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Http\Requests\Bookings\StoreBookingRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Solicitudes y lectura de reservas: `POST /bookings`, `GET /bookings` y `GET /bookings/{folio}`. */
final class BookingsController extends Controller
{
    /** `POST /bookings` (RF-07): `201 { bookingId, folio }`. El comensal es quien tiene la sesión. */
    public function store(StoreBookingRequest $request, SubmitBookingRequest $submit): JsonResponse
    {
        $actor = ActorResolver::from($request);

        return ApiResponse::result(
            $submit->execute($request->toInput($actor->userId)),
            static fn (SubmitBookingRequestOutput $created): array => ['bookingId' => $created->bookingId, 'folio' => $created->folio],
            Response::HTTP_CREATED,
        );
    }

    /**
     * `GET /bookings`: `BookingView[]` según quién pregunta. Comensal → las suyas (la más reciente primero); aliado → las de su
     * perfil (por fecha del servicio); administrador → `[]` (usa `GET /admin/bookings`); editor (contenido y SEO, sin acceso a
     * reservas) → `[]`.
     */
    public function index(Request $request, BookingQueries $queries): JsonResponse
    {
        $actor = ActorResolver::from($request);
        $views = match ($actor->role) {
            UserRole::Diner => $queries->listForDiner($actor->userId),
            UserRole::Ally => $queries->listForAllyUser($actor->userId),
            UserRole::Admin, UserRole::Editor => [],
        };

        return ApiResponse::data(BookingPresenter::views($views));
    }

    /**
     * `GET /bookings/{folio}` (folio o UUID): `{ view: BookingView, hasReview }`. Solo la ven su comensal, su aliado y el
     * administrador; a cualquier otra persona se le responde `404` (no `403`), para no revelar que existe.
     */
    public function show(string $folio, Request $request, BookingLocator $locator, BookingQueries $queries): JsonResponse
    {
        $actor = ActorResolver::from($request);
        $view = $locator->find($folio);
        if ($view === null || ! BookingAccess::canView($actor, $view)) {
            return BookingLocator::notFound();
        }

        return ApiResponse::data(BookingPresenter::detail($view, $queries->hasReview($view->booking->id())));
    }
}
