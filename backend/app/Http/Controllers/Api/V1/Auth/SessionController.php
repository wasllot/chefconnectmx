<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Application\UseCases\Identity\GetCurrentUser;
use App\Application\UseCases\Identity\SignIn;
use App\Application\UseCases\Identity\SignOut;
use App\Application\UseCases\Identity\SignOutInput;
use App\Http\Controllers\Controller;
use App\Http\Presenters\SessionUserPresenter;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sesión: `POST /auth/login`, `POST /auth/logout` y `GET /auth/me`. */
final class SessionController extends Controller
{
    public function login(LoginRequest $request, SignIn $signIn): JsonResponse
    {
        $result = $signIn->execute($request->toInput());
        if ($result->isErr()) {
            return ApiResponse::domainError($result->error());
        }

        return ApiResponse::data(SessionUserPresenter::session($result->value()));
    }

    /** Revoca el token con el que llegó la petición. */
    public function logout(Request $request, SignOut $signOut): JsonResponse
    {
        $token = $request->bearerToken();
        if ($token !== null) {
            $signOut->execute(new SignOutInput(ActorResolver::from($request), $token));
        }

        return ApiResponse::noContent();
    }

    public function me(Request $request, GetCurrentUser $currentUser): JsonResponse
    {
        $user = $currentUser->execute(ActorResolver::from($request));

        return $user === null
            ? ApiResponse::error('unauthenticated', 'Inicia sesión para continuar', [], Response::HTTP_UNAUTHORIZED)
            : ApiResponse::data(SessionUserPresenter::user($user));
    }
}
