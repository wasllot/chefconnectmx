<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Actor;
use App\Application\Uploads\UploadedFile;

/** `POST /admin/media` (multipart): los archivos (`files[]`) y, opcional, la carpeta. */
final readonly class UploadMediaInput
{
    /** @param  list<UploadedFile>  $files */
    public function __construct(
        public Actor $actor,
        public array $files,
        public ?string $folderId = null,
    ) {}
}
