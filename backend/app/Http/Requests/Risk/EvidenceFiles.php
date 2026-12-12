<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\Uploads\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile as HttpUploadedFile;

/**
 * Archivos de evidencia de una petición multipart: las partes `evidence[]` (o `evidence[0]`, `evidence[1]`…). Su tipo real y su
 * tamaño los valida el caso de uso; aquí solo se detecta una parte rota (más grande de lo que acepta PHP, cortada).
 */
final class EvidenceFiles
{
    /** @return list<HttpUploadedFile|mixed> */
    private static function parts(Request $request): array
    {
        $parts = $request->allFiles()['evidence'] ?? [];

        return array_values(is_array($parts) ? $parts : [$parts]);
    }

    public static function hasInvalid(Request $request): bool
    {
        foreach (self::parts($request) as $part) {
            if (! $part instanceof HttpUploadedFile || ! $part->isValid()) {
                return true;
            }
        }

        return false;
    }

    /** @return list<UploadedFile> */
    public static function of(Request $request): array
    {
        $files = [];
        foreach (self::parts($request) as $part) {
            if ($part instanceof HttpUploadedFile && $part->isValid()) {
                $files[] = new UploadedFile(
                    fileName: $part->getClientOriginalName(),
                    contentType: (string) $part->getClientMimeType(),
                    data: (string) $part->get(),
                );
            }
        }

        return $files;
    }
}
