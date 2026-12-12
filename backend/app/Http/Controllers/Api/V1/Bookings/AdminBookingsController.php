<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Bookings\ExecuteRefund;
use App\Application\UseCases\Bookings\ExecuteRefundInput;
use App\Http\Controllers\Controller;
use App\Http\Presenters\BookingPresenter;
use App\Http\Requests\Bookings\AdminBookingsRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reservas y reembolsos del panel de administración: `GET /admin/bookings` y `POST /admin/refunds/{id}/execute`. */
final class AdminBookingsController extends Controller
{
    /** `GET /admin/bookings?limit=&status=` (solo administrador): `BookingView[]`, las más recientes primero. */
    public function index(AdminBookingsRequest $request, BookingQueries $queries): JsonResponse
    {
        $admin = ActorResolver::from($request)->requireAdmin();
        if ($admin->isErr()) {
            return ApiResponse::domainError($admin->error());
        }

        return ApiResponse::data(BookingPresenter::views($queries->listRecent($request->limit(), $request->status())));
    }

    /**
     * `POST /admin/refunds/{id}/execute`: ejecuta en la pasarela un reembolso pendiente (RF-11). Responde `null`. Que solo lo
     * haga el administrador lo decide `ExecuteRefund` (`403 forbidden`); `refund_not_applicable` si ya se ejecutó;
     * `502 payment_gateway_failure` si la pasarela falla (queda pendiente y se puede reintentar).
     */
    public function executeRefund(string $id, Request $request, ExecuteRefund $executeRefund): JsonResponse
    {
        return ApiResponse::result($executeRefund->execute(new ExecuteRefundInput(
            refundId: $id,
            actor: ActorResolver::from($request),
        )));
    }
}
