<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Application\UseCases\Studio\StudioReader;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StudioPresenter;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /ally/studio` (cualquier sesión): el panel de quien pregunta y su lista de verificación para publicar. Quien no tiene
 * perfil de aliado recibe `{ studio: null, readiness: null }` (no es un error: el front decide qué mostrar).
 */
final class StudioController extends Controller
{
    public function __invoke(Request $request, StudioReader $reader): JsonResponse
    {
        return ApiResponse::data(StudioPresenter::state($reader->getWithReadiness(ActorResolver::from($request)->userId)));
    }
}
