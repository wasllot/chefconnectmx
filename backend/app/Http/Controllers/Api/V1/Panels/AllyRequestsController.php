<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Panels;

use App\Application\UseCases\Panels\Ally\AllyPanelInput;
use App\Application\UseCases\Panels\Ally\AllyRequests;
use App\Application\UseCases\Panels\Ally\GetAllyRequests;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Panels\AllyPanelPresenter;
use App\Http\Requests\Panels\PanelRangeRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/**
 * `GET /panel/ally/requests` (A-02): bandeja de solicitudes del aliado con el detalle completo (alergias, dirección, platillos,
 * notas y check-in), agrupada en pendientes, esperando pago, próximas e historial. El administrador puede pasar `?allyId=`.
 */
final class AllyRequestsController extends Controller
{
    public function __invoke(PanelRangeRequest $request, GetAllyRequests $requests): JsonResponse
    {
        return ApiResponse::result(
            $requests->execute(new AllyPanelInput(ActorResolver::from($request), $request->allyId())),
            static fn (AllyRequests $value): array => AllyPanelPresenter::requests($value),
        );
    }
}
