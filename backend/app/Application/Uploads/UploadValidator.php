<?php

declare(strict_types=1);

namespace App\Application\Uploads;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Validación de archivos subidos (equivale a `application/uploads.ts`). */
final class UploadValidator
{
    /** Tamaño máximo de un archivo: 8 MiB. */
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

    public const PDF = 'pdf';

    public const IMAGE = 'image';

    /**
     * Valida un archivo subido: tamaño, tipo declarado y firma real de los primeros bytes (no se confía en la extensión
     * ni en el `Content-Type` que manda el navegador). Devuelve el tipo y la extensión verificados.
     *
     * Firmas aceptadas: PDF (`%PDF`), JPEG (`FF D8 FF`), PNG (`89 PNG`) y WebP (`RIFF`····`WEBP`).
     * Rechaza archivos vacíos o mayores a 8 MiB con `upload_invalid`.
     *
     * @param  list<'pdf'|'image'>  $allowed  Familias permitidas; las fotos de perfil usan solo `['image']`.
     * @return Result<ValidatedUpload>
     */
    public static function validate(UploadedFile $file, array $allowed = [self::PDF, self::IMAGE]): Result
    {
        $size = strlen($file->data);
        if ($size === 0 || $size > self::MAX_UPLOAD_BYTES) {
            return Result::fail(ErrorCode::UploadInvalid, 'Tamaño de archivo no permitido', ['bytes' => $size]);
        }

        $detected = self::detect($file->data);
        if ($detected === null) {
            return Result::fail(ErrorCode::UploadInvalid, 'Tipo de archivo no permitido');
        }

        $isPdf = $detected->contentType === 'application/pdf';
        if (($isPdf && ! in_array(self::PDF, $allowed, true)) || (! $isPdf && ! in_array(self::IMAGE, $allowed, true))) {
            return Result::fail(ErrorCode::UploadInvalid, 'Tipo de archivo no permitido');
        }

        return Result::ok($detected);
    }

    /** Tipo real por la firma de los primeros bytes, o `null` si no es PDF/JPEG/PNG/WebP. */
    private static function detect(string $data): ?ValidatedUpload
    {
        return match (true) {
            str_starts_with($data, "\x25\x50\x44\x46") => new ValidatedUpload('application/pdf', 'pdf'),
            str_starts_with($data, "\xFF\xD8\xFF") => new ValidatedUpload('image/jpeg', 'jpg'),
            str_starts_with($data, "\x89\x50\x4E\x47") => new ValidatedUpload('image/png', 'png'),
            // "RIFF" ···· "WEBP" (el TS exige además más de 12 bytes)
            str_starts_with($data, 'RIFF') && strlen($data) > 12 && substr($data, 8, 4) === 'WEBP' => new ValidatedUpload('image/webp', 'webp'),
            default => null,
        };
    }
}
