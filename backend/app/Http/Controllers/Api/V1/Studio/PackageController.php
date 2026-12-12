<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Application\UseCases\Studio\ArchivePackage;
use App\Application\UseCases\Studio\ArchivePackageInput;
use App\Application\UseCases\Studio\SavePackage;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StudioPresenter;
use App\Http\Requests\Studio\SavePackageRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Paquetes del aliado: `PUT /ally/packages` (crea o edita; versiona si ya tiene reservas) y `DELETE /ally/packages/{id}`. */
final class PackageController extends Controller
{
    public function save(SavePackageRequest $request, SavePackage $savePackage): JsonResponse
    {
        $result = $savePackage->execute($request->toInput());

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::savedPackage($result->value()));
    }

    public function archive(Request $request, string $id, ArchivePackage $archivePackage): JsonResponse
    {
        $result = $archivePackage->execute(new ArchivePackageInput(ActorResolver::from($request), $id));

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::change($result->value()));
    }
}
