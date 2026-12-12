<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Media\UploadMedia;
use App\Application\UseCases\Media\UploadMediaInput;
use App\Http\Responses\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /admin/media` (multipart): `files[]` (1 a 20) y `folderId?`. Sin archivos o con una subida fallida es `upload_invalid`; el
 * tipo real (por firma) y el tamaño máximo los decide el caso de uso.
 */
final class UploadMediaRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:'.UploadMedia::MAX_FILES],
            'files.*' => ['required', 'file'],
            'folderId' => ['nullable', 'string', 'uuid'],
        ];
    }

    public function toInput(): UploadMediaInput
    {
        $files = [];
        foreach ((array) $this->file('files', []) as $file) {
            if (! $file instanceof HttpUploadedFile || ! $file->isValid()) {
                throw self::invalid([]);
            }
            $files[] = new UploadedFile($file->getClientOriginalName(), (string) $file->getClientMimeType(), (string) $file->get());
        }

        return new UploadMediaInput($this->actor(), $files, $this->text('folderId'));
    }

    protected function failedValidation(Validator $validator): never
    {
        throw self::invalid($validator->errors()->toArray());
    }

    /** @param  array<string, mixed>  $fields */
    private static function invalid(array $fields): HttpResponseException
    {
        return new HttpResponseException(ApiResponse::error(
            'upload_invalid',
            'Los archivos no son válidos',
            $fields === [] ? [] : ['fields' => $fields],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        ));
    }
}
