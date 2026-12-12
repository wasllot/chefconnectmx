<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Postsale;

use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Postsale\SubmitReviewRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /bookings/{folio}/review` (comensal): califica una reserva concluida. `{ data: null }`; si la reserva no existe, `404`.
 * Quién puede reseñar (el comensal, una sola vez, ya concluida) lo decide el caso de uso (`review_not_allowed`).
 */
final class BookingReviewController extends Controller
{
    public function __invoke(SubmitReviewRequest $request, BookingQueries $queries, SubmitReview $submit, string $folio): JsonResponse
    {
        $bookingId = BookingReference::resolve($queries, $folio);
        if ($bookingId === null) {
            return ApiResponse::error('not_found', 'La reserva no existe', [], Response::HTTP_NOT_FOUND);
        }

        return ApiResponse::result($submit->execute($request->toInput(ActorResolver::from($request), $bookingId)));
    }
}
