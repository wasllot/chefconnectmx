<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Application\UseCases\Identity\RegisterAccount;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SessionUserPresenter;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** `POST /auth/register`: crea la cuenta (comensal) y, si no hay que verificar el correo, abre la sesión. */
final class RegistrationController extends Controller
{
    public function __invoke(RegisterRequest $request, RegisterAccount $register): JsonResponse
    {
        $result = $register->execute($request->toInput());
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }

        return ApiResponse::data(SessionUserPresenter::registration($result->value()), JsonResponse::HTTP_CREATED);
    }
}
