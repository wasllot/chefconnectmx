<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Bookings;

use App\Application\UseCases\Bookings\AllyAvailability;
use App\Application\UseCases\Bookings\GetAllyAvailability;
use App\Application\UseCases\Bookings\GetAllyAvailabilityInput;
use App\Http\Controllers\Controller;
use App\Http\Presenters\OperationsPresenter;
use App\Http\Requests\Bookings\AvailabilityRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * `GET /allies/{allyId}/availability?from&to` (pública): qué días y horarios atiende un aliado reservable, sus fechas bloqueadas,
 * horarios ocupados y semanas llenas. Informativa: la solicitud se vuelve a validar al enviarse.
 */
final class AllyAvailabilityController extends Controller
{
    public function __invoke(string $allyId, AvailabilityRequest $request, GetAllyAvailability $availability): JsonResponse
    {
        return ApiResponse::result(
            $availability->execute(new GetAllyAvailabilityInput(strtolower($allyId), $request->from(), $request->to())),
            static fn (AllyAvailability $value): array => OperationsPresenter::availability($value),
        );
    }
}
