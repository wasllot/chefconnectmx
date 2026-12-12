<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Application\UseCases\Studio\SaveAvailability;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StudioPresenter;
use App\Http\Requests\Studio\SaveAvailabilityRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** `PUT /ally/availability`: reemplaza el horario semanal y las fechas bloqueadas; responde `{ unpublished }`. */
final class AvailabilityController extends Controller
{
    public function __invoke(SaveAvailabilityRequest $request, SaveAvailability $saveAvailability): JsonResponse
    {
        $result = $saveAvailability->execute($request->toInput());

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::change($result->value()));
    }
}
