<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\Uploads\UploadedFile;
use App\Application\Uploads\UploadValidator;
use App\Http\Responses\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /ally/gallery` y `PUT /ally/avatar` (multipart; el PUT llega como POST con `_method=PUT`): la parte `file`. Sin archivo,
 * con la subida fallida o de más de 8 MB es `upload_invalid` (como la acción del front anterior); el tipo real lo verifica el
 * caso de uso por la firma de los bytes, no por la extensión ni el `Content-Type`.
 */
final class PhotoUploadRequest extends AllyRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.intdiv(UploadValidator::MAX_UPLOAD_BYTES, 1024)],
        ];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');
        if (! $file instanceof HttpUploadedFile) {
            throw self::invalid([]);
        }

        return new UploadedFile(
            fileName: $file->getClientOriginalName(),
            contentType: (string) $file->getClientMimeType(),
            data: (string) $file->get(),
        );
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
            'El archivo no es válido',
            $fields === [] ? [] : ['fields' => $fields],
            Response::HTTP_UNPROCESSABLE_ENTITY,
        ));
    }
}
