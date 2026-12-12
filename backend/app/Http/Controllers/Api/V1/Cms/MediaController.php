<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\Ports\Cms\MediaQueries;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Media\DeleteMedia;
use App\Application\UseCases\Media\UpdateMedia;
use App\Application\UseCases\Media\UploadMedia;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Cms\CmsPresenter;
use App\Http\Presenters\Cms\CmsResponse;
use App\Http\Presenters\Cms\MediaPresenter;
use App\Http\Requests\Cms\ListMediaRequest;
use App\Http\Requests\Cms\UpdateMediaRequest;
use App\Http\Requests\Cms\UploadMediaRequest;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Biblioteca de medios (`/admin/media`): listado, subida con derivados, detalle, edición, borrado y dónde se usa. */
final class MediaController extends Controller
{
    public function index(ListMediaRequest $request, MediaQueries $media): JsonResponse
    {
        return ApiResponse::data(CmsPresenter::paginated($media->list($request->filter()), MediaPresenter::item(...)));
    }

    public function store(UploadMediaRequest $request, UploadMedia $upload): JsonResponse
    {
        return CmsResponse::result(
            $upload->execute($request->toInput()),
            static fn (array $assets): array => ['items' => array_map(static fn (MediaAsset $a): array => MediaPresenter::asset($a, 0), $assets)],
            201,
        );
    }

    public function show(MediaQueries $media, string $id): JsonResponse
    {
        $item = $media->item($id);

        return $item === null ? ApiResponse::failure(ErrorCode::NotFound, 'El medio no existe') : ApiResponse::data(MediaPresenter::item($item));
    }

    public function update(UpdateMediaRequest $request, UpdateMedia $updateMedia, MediaQueries $media, string $id): JsonResponse
    {
        $result = $updateMedia->execute($request->toInput($id));
        if ($result->isErr()) {
            return CmsResponse::error($result->error());
        }
        $item = $media->item($id);

        return ApiResponse::data($item === null ? MediaPresenter::asset($result->value()) : MediaPresenter::item($item));
    }

    public function destroy(Request $request, DeleteMedia $deleteMedia, string $id): JsonResponse
    {
        return CmsResponse::result($deleteMedia->execute(new CmsActionInput(ActorResolver::from($request), $id)));
    }

    public function usage(MediaQueries $media, string $id): JsonResponse
    {
        if ($media->item($id) === null) {
            return ApiResponse::failure(ErrorCode::NotFound, 'El medio no existe');
        }

        return ApiResponse::data(array_map(MediaPresenter::usage(...), $media->usagesOf($id)));
    }
}
