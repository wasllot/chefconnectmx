<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\UseCases\Cms\RestoreVersion;
use App\Application\UseCases\Cms\SaveDraft;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Requests\Cms\ListVersionsRequest;
use App\Http\Requests\Cms\RestoreVersionRequest;
use App\Http\Requests\Cms\SaveDraftRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Versiones de una página: historial, una versión con su contenido, guardar borrador (autoguardado) y restaurar. */
final class PageVersionsController extends Controller
{
    public function index(ListVersionsRequest $request, CmsQueries $queries, string $id): JsonResponse
    {
        if ($queries->findPage($id) === null) {
            return ApiResponse::failure(ErrorCode::NotFound, 'La página no existe');
        }

        return ApiResponse::data(array_map(CmsPresenter::versionSummary(...), $queries->versions($id, $request->kind(), $request->limit())));
    }

    public function show(CmsQueries $queries, string $id, string $versionNo): JsonResponse
    {
        $version = ctype_digit($versionNo) ? $queries->version($id, (int) $versionNo) : null;

        return $version === null
            ? ApiResponse::failure(ErrorCode::NotFound, 'Esa versión no existe')
            : ApiResponse::data(CmsPresenter::version($version));
    }

    public function saveDraft(SaveDraftRequest $request, SaveDraft $saveDraft, string $id): JsonResponse
    {
        return CmsResponse::result($saveDraft->execute($request->toInput($id)));
    }

    public function restore(RestoreVersionRequest $request, RestoreVersion $restoreVersion, string $id): JsonResponse
    {
        return CmsResponse::result($restoreVersion->execute($request->toInput($id)), static fn (int $versionNo): array => ['versionNo' => $versionNo]);
    }
}
