<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Risk;

use App\Application\UseCases\Support\EmailDeliveries;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Presenters\RiskPresenter;
use App\Http\Requests\Risk\ListEmailsRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Bandeja de salida (M-07), solo el administrador: la lista con filtros por estado y tipo (`GET /admin/emails`), el detalle con el
 * texto y el HTML (`GET /admin/emails/{id}`) y «Reenviar» para los fallidos (`POST /admin/emails/{id}/resend`).
 */
final class EmailsController extends AdminController
{
    protected static function readActions(): array
    {
        return ['index', 'show'];
    }

    public function index(ListEmailsRequest $request, EmailDeliveries $emails): JsonResponse
    {
        return ApiResponse::result(
            $emails->list(ActorResolver::from($request), $request->filters(), $request->pageRequest()),
            RiskPresenter::emailList(...),
        );
    }

    public function show(Request $request, EmailDeliveries $emails, int $id): JsonResponse
    {
        return ApiResponse::result($emails->find(ActorResolver::from($request), $id), RiskPresenter::emailDetail(...));
    }

    public function resend(Request $request, EmailDeliveries $emails, int $id): JsonResponse
    {
        return ApiResponse::result($emails->resend(ActorResolver::from($request), $id));
    }
}
