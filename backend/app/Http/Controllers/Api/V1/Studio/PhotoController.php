<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Studio;

use App\Application\UseCases\Studio\AddGalleryPhoto;
use App\Application\UseCases\Studio\AddGalleryPhotoInput;
use App\Application\UseCases\Studio\RemoveGalleryPhoto;
use App\Application\UseCases\Studio\SetAvatar;
use App\Application\UseCases\Studio\SetAvatarInput;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StudioPresenter;
use App\Http\Requests\Studio\PhotoUploadRequest;
use App\Http\Requests\Studio\RemoveGalleryPhotoRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Fotos del aliado: `POST /ally/gallery` y `PUT /ally/avatar` (multipart, parte `file`; responden `{ path }`, la ruta relativa en
 * `ally-media`) y `DELETE /ally/gallery` (`{ path }`; responde `{ unpublished }`).
 */
final class PhotoController extends Controller
{
    public function addToGallery(PhotoUploadRequest $request, AddGalleryPhoto $addPhoto): JsonResponse
    {
        $result = $addPhoto->execute(new AddGalleryPhotoInput($request->actor(), $request->upload()));

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::savedPhoto($result->value()));
    }

    public function removeFromGallery(RemoveGalleryPhotoRequest $request, RemoveGalleryPhoto $removePhoto): JsonResponse
    {
        $result = $removePhoto->execute($request->toInput());

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::change($result->value()));
    }

    public function setAvatar(PhotoUploadRequest $request, SetAvatar $setAvatar): JsonResponse
    {
        $result = $setAvatar->execute(new SetAvatarInput($request->actor(), $request->upload()));

        return $result->isErr()
            ? ApiResponse::domainError($result->error())
            : ApiResponse::data(StudioPresenter::savedPhoto($result->value()));
    }
}
