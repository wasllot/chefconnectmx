<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Application\UseCases\Identity\RedeemEmailLink;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SessionUserPresenter;
use App\Http\Requests\Auth\RedeemEmailLinkRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** `POST /auth/email-link/redeem`: canjea el código de un enlace del correo y abre la sesión. */
final class EmailLinkController extends Controller
{
    public function __invoke(RedeemEmailLinkRequest $request, RedeemEmailLink $redeem): JsonResponse
    {
        $result = $redeem->execute($request->toInput());
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }

        return ApiResponse::data(SessionUserPresenter::session($result->value()));
    }
}
