<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\ReadModels\AdminReader;
use App\Application\UseCases\Moderation\ReviewAllyApplication;
use App\Http\Presenters\AdminPresenter;
use App\Http\Requests\Admin\ListApplicationsRequest;
use App\Http\Requests\Admin\ReviewApplicationRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/** Solicitudes de alta de aliados: `GET /admin/applications` y `POST /admin/applications/{allyId}/review`. */
final class ApplicationsController extends AdminController
{
    protected static function readActions(): array
    {
        return ['index'];
    }

    public function index(ListApplicationsRequest $request, AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list(
            $admin->listApplications($request->statuses()),
            AdminPresenter::application(...),
        ));
    }

    public function review(ReviewApplicationRequest $request, ReviewAllyApplication $review, string $allyId): JsonResponse
    {
        return ApiResponse::result($review->execute($request->toInput(ActorResolver::from($request), $allyId)));
    }
}
