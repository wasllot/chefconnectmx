<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Application\UseCases\Identity\RequestPasswordReset;
use App\Application\UseCases\Identity\UpdatePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/** Contraseña: `POST /auth/password/forgot` (enlace por correo) y `PUT /auth/password` (cambio con sesión). */
final class PasswordController extends Controller
{
    /** Responde siempre `null`: no revela si el correo tiene cuenta. */
    public function forgot(ForgotPasswordRequest $request, RequestPasswordReset $requestReset): JsonResponse
    {
        $requestReset->execute($request->toInput());

        return ApiResponse::noContent();
    }

    public function update(UpdatePasswordRequest $request, UpdatePassword $updatePassword): JsonResponse
    {
        return ApiResponse::result($updatePassword->execute($request->toInput(ActorResolver::from($request))));
    }
}
