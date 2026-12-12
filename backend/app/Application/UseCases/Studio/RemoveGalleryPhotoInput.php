<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;

final readonly class RemoveGalleryPhotoInput
{
    /**
     * @param  string  $path  Ruta de la foto dentro del bucket `ally-media` (como la devuelve `AddGalleryPhoto`).
     */
    public function __construct(
        public Actor $actor,
        public string $path,
    ) {}
}
