<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\SeoQueries;
use App\Application\UseCases\Seo\RedirectNotFound;
use App\Application\UseCases\Seo\UpdateNotFound;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\SeoPresenter;
use App\Http\Requests\Cms\ListNotFoundRequest;
use App\Http\Requests\Cms\RedirectNotFoundRequest;
use App\Http\Requests\Cms\UpdateNotFoundRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Monitor de 404 (`/admin/seo/not-found`): listado, ignorar/reabrir y crear una redirección desde una ruta. */
final class NotFoundController extends Controller
{
    public function index(ListNotFoundRequest $request, SeoQueries $seo): JsonResponse
    {
        return ApiResponse::data(CmsPresenter::paginated($seo->notFound($request->filter()), SeoPresenter::notFound(...)));
    }

    public function update(UpdateNotFoundRequest $request, UpdateNotFound $update, string $id): JsonResponse
    {
        return CmsResponse::result($update->execute($request->toInput((int) $id)));
    }

    public function redirect(RedirectNotFoundRequest $request, RedirectNotFound $redirect, string $id): JsonResponse
    {
        return CmsResponse::result($redirect->execute($request->toInput((int) $id)), static fn (string $redirectId): array => ['redirectId' => $redirectId], 201);
    }
}
