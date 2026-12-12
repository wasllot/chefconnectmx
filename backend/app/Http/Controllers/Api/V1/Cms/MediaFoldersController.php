<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\MediaQueries;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Media\DeleteMediaFolder;
use App\Application\UseCases\Media\SaveMediaFolder;
use App\Domain\Cms\Media\MediaFolder;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\MediaPresenter;
use App\Http\Requests\Cms\SaveFolderRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Carpetas de medios (`/admin/media/folders`): CRUD; solo se borran vacías (`409 folder_not_empty`). */
final class MediaFoldersController extends Controller
{
    public function index(MediaQueries $media): JsonResponse
    {
        return ApiResponse::data(array_map(MediaPresenter::folderRow(...), $media->folders()));
    }

    public function store(SaveFolderRequest $request, SaveMediaFolder $saveFolder): JsonResponse
    {
        return CmsResponse::result($saveFolder->execute($request->toInput(null)), static fn (MediaFolder $f): array => MediaPresenter::folder($f), 201);
    }

    public function update(SaveFolderRequest $request, SaveMediaFolder $saveFolder, string $id): JsonResponse
    {
        return CmsResponse::result($saveFolder->execute($request->toInput($id)), static fn (MediaFolder $f): array => MediaPresenter::folder($f));
    }

    public function destroy(Request $request, DeleteMediaFolder $deleteFolder, string $id): JsonResponse
    {
        return CmsResponse::result($deleteFolder->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }
}
