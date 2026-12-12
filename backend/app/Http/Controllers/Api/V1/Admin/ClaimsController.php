<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\ReadModels\AdminReader;
use App\Application\UseCases\Claims\ResolveClaim;
use App\Http\Presenters\AdminPresenter;
use App\Http\Requests\Admin\ListClaimsRequest;
use App\Http\Requests\Admin\ResolveClaimRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/** Reclamaciones: `GET /admin/claims?status=` y `POST /admin/claims/{id}/resolve`. */
final class ClaimsController extends AdminController
{
    protected static function readActions(): array
    {
        return ['index'];
    }

    public function index(ListClaimsRequest $request, AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list($admin->listClaims($request->status()), AdminPresenter::claim(...)));
    }

    public function resolve(ResolveClaimRequest $request, ResolveClaim $resolve, string $id): JsonResponse
    {
        return ApiResponse::result($resolve->execute($request->toInput(ActorResolver::from($request), $id)));
    }
}
