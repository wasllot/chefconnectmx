<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Actor;
use App\Domain\Shared\LocalizedText;

/**
 * `PATCH /admin/media/{id}`: los campos `null` no cambian. `folderId` solo cambia si `changeFolder` (para poder sacarlo de su
 * carpeta).
 */
final readonly class UpdateMediaInput
{
    public function __construct(
        public Actor $actor,
        public string $id,
        public ?LocalizedText $alt = null,
        public ?LocalizedText $title = null,
        public ?LocalizedText $caption = null,
        public bool $changeFolder = false,
        public ?string $folderId = null,
        public ?int $focalX = null,
        public ?int $focalY = null,
    ) {}
}
