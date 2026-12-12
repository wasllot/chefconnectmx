<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;
use App\Application\Uploads\UploadedFile;

final readonly class AddGalleryPhotoInput
{
    public function __construct(
        public Actor $actor,
        public UploadedFile $file,
    ) {}
}
