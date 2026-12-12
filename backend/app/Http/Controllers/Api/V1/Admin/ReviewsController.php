<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\ReadModels\AdminReader;
use App\Application\UseCases\Reviews\ModerateReview;
use App\Application\UseCases\Reviews\ModerateReviewInput;
use App\Http\Presenters\AdminPresenter;
use App\Http\Requests\Admin\ListLimitRequest;
use App\Http\Requests\Admin\VisibilityRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;

/** Moderación de reseñas: `GET /admin/reviews?limit=` y `POST /admin/reviews/{id}/moderate`. */
final class ReviewsController extends AdminController
{
    /** Reseñas que muestra el panel si no se pide otro número. */
    private const DEFAULT_LIMIT = 100;

    protected static function readActions(): array
    {
        return ['index'];
    }

    public function index(ListLimitRequest $request, AdminReader $admin): JsonResponse
    {
        return ApiResponse::data(AdminPresenter::list(
            $admin->listReviews($request->limit(self::DEFAULT_LIMIT)),
            AdminPresenter::review(...),
        ));
    }

    public function moderate(VisibilityRequest $request, ModerateReview $moderate, string $id): JsonResponse
    {
        return ApiResponse::result($moderate->execute(new ModerateReviewInput($id, $request->visible(), ActorResolver::from($request))));
    }
}
