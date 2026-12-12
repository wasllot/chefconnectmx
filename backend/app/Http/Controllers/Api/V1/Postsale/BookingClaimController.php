<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Postsale;

use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Claims\OpenClaim;
use App\Http\Controllers\Controller;
use App\Http\Requests\Postsale\OpenClaimRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /bookings/{folio}/claims` (comensal): abre una reclamación, con evidencia opcional en multipart (`evidence[]`, M-03).
 * `201 { claimId }`; si la reserva no existe, `404`. Que sea el comensal, que la ventana siga abierta y que los archivos sean válidos
 * lo decide el caso de uso (`forbidden`, `claim_window_closed`, `upload_invalid`).
 */
final class BookingClaimController extends Controller
{
    public function __invoke(OpenClaimRequest $request, BookingQueries $queries, OpenClaim $open, string $folio): JsonResponse
    {
        $bookingId = BookingReference::resolve($queries, $folio);
        if ($bookingId === null) {
            return ApiResponse::error('not_found', 'La reserva no existe', [], Response::HTTP_NOT_FOUND);
        }
        if ($request->hasInvalidUpload()) {
            return ApiResponse::error('upload_invalid', 'Un archivo de evidencia no llegó completo', [], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return ApiResponse::result(
            $open->execute($request->toInput(ActorResolver::from($request), $bookingId)),
            static fn (string $claimId): array => ['claimId' => $claimId],
            Response::HTTP_CREATED,
        );
    }
}
