<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\UseCases\Studio\RemoveGalleryPhotoInput;

/** `DELETE /ally/gallery`: `{ path }` (la ruta que devolvió `POST /ally/gallery`). Que la foto sea suya lo decide el caso de uso. */
final class RemoveGalleryPhotoRequest extends AllyRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:500'],
        ];
    }

    public function toInput(): RemoveGalleryPhotoInput
    {
        return new RemoveGalleryPhotoInput($this->actor(), self::asString($this->validated('path')));
    }
}
