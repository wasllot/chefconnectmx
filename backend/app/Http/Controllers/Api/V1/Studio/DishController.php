<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Application\UseCases\Studio\ArchiveDish;
use App\Application\UseCases\Studio\ArchiveDishInput;
use App\Application\UseCases\Studio\SaveDish;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StudioPresenter;
use App\Http\Requests\Studio\SaveDishRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Platillos del aliado: `POST /ally/dishes` (crea o edita) y `DELETE /ally/dishes/{id}` (archiva). */
final class DishController extends Controller
{
    public function save(SaveDishRequest $request, SaveDish $saveDish): JsonResponse
    {
        $result = $saveDish->execute($request->toInput());

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::savedDish($result->value()));
    }

    public function archive(Request $request, string $id, ArchiveDish $archiveDish): JsonResponse
    {
        $result = $archiveDish->execute(new ArchiveDishInput(ActorResolver::from($request), $id));

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::change($result->value()));
    }
}
