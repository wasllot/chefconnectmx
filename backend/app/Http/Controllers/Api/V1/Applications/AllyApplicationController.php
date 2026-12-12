<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Applications;

use App\Application\UseCases\Moderation\SubmitAllyApplication;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\SubmitAllyApplicationRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /ally-applications` (cualquier sesión): solicitud de alta de aliado con sus cinco documentos (multipart). `201 { allyId }`.
 * Quien fue rechazado puede volver a enviarla; el caso de uso decide todo lo demás.
 */
final class AllyApplicationController extends Controller
{
    public function __invoke(SubmitAllyApplicationRequest $request, SubmitAllyApplication $submit): JsonResponse
    {
        if ($request->hasInvalidUpload()) {
            return ApiResponse::failure(ErrorCode::UploadInvalid, 'No se pudo recibir uno de los archivos');
        }

        return ApiResponse::result(
            $submit->execute($request->toInput(ActorResolver::from($request))),
            static fn (string $allyId): array => ['allyId' => $allyId],
            Response::HTTP_CREATED,
        );
    }
}
