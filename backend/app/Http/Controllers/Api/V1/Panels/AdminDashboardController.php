<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Panels;

use App\Application\UseCases\Panels\Admin\AdminInput;
use App\Application\UseCases\Panels\Admin\AdminOverview;
use App\Application\UseCases\Panels\Admin\AdminRangeInput;
use App\Application\UseCases\Panels\Admin\GetAdminOverview;
use App\Application\UseCases\Panels\Admin\GetAdminTimeseries;
use App\Application\UseCases\Panels\Admin\GetWorkQueue;
use App\Application\UseCases\Panels\Admin\Timeseries;
use App\Application\UseCases\Panels\Admin\WorkQueue;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Panels\AdminPanelPresenter;
use App\Http\Requests\Panels\PanelRangeRequest;
use App\Http\Requests\Panels\TimeseriesRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tablero del administrador: `GET /panel/admin/overview`, `/timeseries` y `/queue`. La autorización es del caso de uso. */
final class AdminDashboardController extends Controller
{
    public function overview(PanelRangeRequest $request, GetAdminOverview $overview): JsonResponse
    {
        return ApiResponse::result(
            $overview->execute(new AdminRangeInput(ActorResolver::from($request), $request->from(), $request->to())),
            static fn (AdminOverview $value): array => AdminPanelPresenter::overview($value),
        );
    }

    public function timeseries(TimeseriesRequest $request, GetAdminTimeseries $timeseries): JsonResponse
    {
        return ApiResponse::result(
            $timeseries->execute($request->toInput(ActorResolver::from($request))),
            static fn (Timeseries $value): array => AdminPanelPresenter::timeseries($value),
        );
    }

    public function queue(Request $request, GetWorkQueue $queue): JsonResponse
    {
        return ApiResponse::result(
            $queue->execute(new AdminInput(ActorResolver::from($request))),
            static fn (WorkQueue $value): array => AdminPanelPresenter::queue($value),
        );
    }
}
