<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Ports\Clock;
use App\Application\ReadModels\AdminReader;
use App\Domain\Rules\BusinessRules;
use App\Http\Presenters\AdminPresenter;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** `GET /admin/counts`: contadores del tablero (con el reloj y el plazo de liquidación de la API). */
final class DashboardController extends AdminController
{
    protected static function readActions(): array
    {
        return ['counts'];
    }

    public function counts(AdminReader $admin, Clock $clock, BusinessRules $rules): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::counts($admin->counts($clock->now(), $rules->payoutDelayHours)));
    }
}
