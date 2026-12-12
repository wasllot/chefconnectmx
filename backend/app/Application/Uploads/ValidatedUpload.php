<?php

declare(strict_types=1);

namespace App\Application\Uploads;

/** Tipo y extensión verificados por la firma real de un archivo (resultado de `UploadValidator::validate`). */
final readonly class ValidatedUpload
{
    public function __construct(
        public string $contentType,
        public string $extension,
    ) {}
}
