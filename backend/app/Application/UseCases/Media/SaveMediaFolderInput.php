<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Actor;

/**
 * `POST /admin/media/folders` (sin `id`) y `PATCH /admin/media/folders/{id}`. Al editar, `name = null` no cambia el nombre y
 * `parentId` solo cambia si `changeParent`.
 */
final readonly class SaveMediaFolderInput
{
    public function __construct(
        public Actor $actor,
        public ?string $id,
        public ?string $name,
        public bool $changeParent = true,
        public ?string $parentId = null,
    ) {}
}
